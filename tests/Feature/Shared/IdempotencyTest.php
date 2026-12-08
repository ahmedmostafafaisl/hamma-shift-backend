<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Shared\Idempotency\IdempotencyKey;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * ADR-005 durable idempotency. Truncation (not transactions) so commits, rollbacks and row
 * locks behave exactly as in production.
 *
 * The test endpoint writes a "probe" row into the cache table, so we can prove the endpoint's
 * own writes and the idempotency key are committed or rolled back together.
 */

uses(DatabaseTruncation::class);

beforeEach(function () {
    app()->instance('idem.calls', 0);

    $handler = function (int $status) {
        return function () use ($status) {
            app()->instance('idem.calls', app('idem.calls') + 1);
            DB::table('cache')->insert(['key' => 'probe-'.Str::random(12), 'value' => 'x', 'expiration' => 0]);

            return $status >= 400
                ? abort($status)
                : response()->json(['data' => ['call' => app('idem.calls')]], $status);
        };
    };

    Route::middleware(['api', 'idempotent:test'])->prefix('api/v1/app/_test')->group(function () use ($handler) {
        Route::post('idem', $handler(201));
        Route::post('idem-fails', $handler(422));
        Route::get('idem', fn () => ['ok' => true]);
    });

    $this->user = User::factory()->create();
});

function probeRows(): int
{
    return DB::table('cache')->where('key', 'like', 'probe-%')->count();
}

it('requires a valid Idempotency-Key header', function (?string $key) {
    $headers = $key === null ? [] : ['Idempotency-Key' => $key];

    $this->actingAs($this->user)
        ->postJson('/api/v1/app/_test/idem', ['a' => 1], $headers)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['Idempotency-Key']]]);

    expect(app('idem.calls'))->toBe(0);
})->with(['missing' => null, 'too short' => 'abc', 'bad characters' => 'key with spaces!!']);

it('requires an authenticated user', function () {
    $this->postJson('/api/v1/app/_test/idem', [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('runs the endpoint once and replays the stored response', function () {
    $key = (string) Str::uuid();

    $first = $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1, 'b' => [2, 3]], ['Idempotency-Key' => $key]);
    $replay = $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['b' => [2, 3], 'a' => 1], ['Idempotency-Key' => $key]);

    $first->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
    $replay->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($replay->json())->toBe($first->json())
        ->and(app('idem.calls'))->toBe(1)
        ->and(probeRows())->toBe(1)
        ->and(IdempotencyKey::query()->count())->toBe(1);
});

it('rejects the same key with a different body', function () {
    $key = (string) Str::uuid();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])->assertCreated();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 2], ['Idempotency-Key' => $key])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'IDEMPOTENCY_CONFLICT');

    expect(app('idem.calls'))->toBe(1);
});

it('keeps keys separate per user', function () {
    $key = (string) Str::uuid();
    $other = User::factory()->create();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])->assertCreated();
    $this->actingAs($other)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect(app('idem.calls'))->toBe(2);
});

it('rolls back the endpoint writes and the key when the endpoint fails, so a retry runs again', function () {
    $key = (string) Str::uuid();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem-fails', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(422);
    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem-fails', ['a' => 1], ['Idempotency-Key' => $key])->assertStatus(422);

    expect(app('idem.calls'))->toBe(2)
        ->and(probeRows())->toBe(0)
        ->and(IdempotencyKey::query()->count())->toBe(0);
});

it('treats an expired key as new and prunes expired keys', function () {
    $key = (string) Str::uuid();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])->assertCreated();

    $this->travel(25)->hours();

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
    expect(app('idem.calls'))->toBe(2);

    $this->travel(25)->hours();
    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

    expect(IdempotencyKey::query()->count())->toBe(0);
});

it('keeps SOS keys for 30 days', function () {
    Route::middleware(['api', 'idempotent:sos'])->post('api/v1/app/_test/sos', fn () => response()->json(['data' => []], 201));

    $this->actingAs($this->user)->postJson('/api/v1/app/_test/sos', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    expect(IdempotencyKey::query()->sole()->expires_at->diffInDays(now(), absolute: true))->toBeGreaterThan(29);
});

it('lets read requests through without a key', function () {
    $this->actingAs($this->user)->getJson('/api/v1/app/_test/idem')->assertOk();
});

it('returns IDEMPOTENCY_IN_PROGRESS while another request holds the same key', function () {
    $key = (string) Str::uuid();

    // A second database connection plays the role of a parallel request that has inserted
    // the key but not committed yet.
    config(['database.connections.mysql_parallel' => config('database.connections.mysql')]);
    $parallel = DB::connection('mysql_parallel');
    $parallel->beginTransaction();
    $parallel->table('idempotency_keys')->insert([
        'owner' => 'user:'.$this->user->getAuthIdentifier(),
        'scope' => 'test',
        'key' => $key,
        'request_hash' => str_repeat('0', 64),
        'expires_at' => now()->addDay(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

    try {
        $this->actingAs($this->user)->postJson('/api/v1/app/_test/idem', ['a' => 1], ['Idempotency-Key' => $key])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'IDEMPOTENCY_IN_PROGRESS')
            ->assertHeader('Retry-After', '1');

        expect(app('idem.calls'))->toBe(0);
    } finally {
        $parallel->rollBack();
        DB::purge('mysql_parallel');
    }
});
