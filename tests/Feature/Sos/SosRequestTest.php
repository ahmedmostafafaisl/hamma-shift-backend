<?php

declare(strict_types=1);

use App\Modules\Sos\Jobs\FanOutSosRequested;
use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Services\SosRecipients;
use App\Shared\Health\HealthAccessLog;
use App\Shared\Outbox\OutboxDispatcher;
use App\Shared\Outbox\OutboxMessage;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Bus\QueueingDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

uses(RefreshDatabase::class);

it('raises an SOS: 201 with IDs and times only, snapshot encrypted, contacts told by SMS', function () {
    $sms = fakeSms();
    $user = sosUser();
    $token = deviceToken($user);

    $response = $this->postJson('/api/v1/app/me/sos', sosBody(['note' => 'Feeling faint near gate 21']), diaryHeaders($token, 'sos-key-000001'))
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.kind', 'medical')
        ->assertJsonMissingPath('data.note')
        ->assertJsonMissingPath('data.medical_snapshot');

    $sos = SosRequest::query()->findOrFail($response->json('data.id'));
    $raw = (array) DB::table('sos_requests')->where('id', $sos->id)->first();

    expect($sos->name)->toBe('Aisha Rahman')
        ->and($raw['name'])->not->toContain('Aisha')
        ->and($raw['note'])->not->toContain('faint')
        ->and($sos->medical_snapshot)->toBeNull()
        ->and($sos->outside_service_area)->toBeFalse()
        ->and(OutboxMessage::query()->where('type', 'sos.requested')->where('aggregate_id', $sos->id)->exists())->toBeTrue()
        ->and(SosLocation::query()->where('sos_id', $sos->id)->count())->toBe(1);

    expect($sms->sent)->toHaveCount(2)
        ->and($sms->sent[0]['phone'])->toBe('+966500000001')
        ->and($sms->sent[0]['message'])->toContain('Aisha Rahman')->toContain('https://maps.google.com/?q=24.467200,39.611200')->toContain('997')
        ->and(SosNotification::query()->where('sos_id', $sos->id)->where('status', 'sent')->count())->toBe(2);

    $this->getJson("/api/v1/app/me/sos/{$sos->id}", asBearer($token))->assertOk()->assertJsonPath('data.contacts_notified', 2);
});

it('copies the medical summary only with sos_share, encrypted with the health key, and logs the read', function () {
    fakeSms();
    $user = sosUser(medical: true);

    $id = $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders(deviceToken($user)))->assertCreated()->json('data.id');
    $sos = SosRequest::query()->findOrFail($id);
    $raw = (string) DB::table('sos_requests')->where('id', $id)->value('medical_snapshot');

    expect($sos->medical_snapshot['allergies']['codes'] ?? null)->toBe(['peanuts'])
        ->and($sos->medical_snapshot['birth_year'] ?? null)->toBe(1960)
        ->and($raw)->not->toContain('peanuts')
        ->and(HealthAccessLog::query()->where('subject_user_id', $user->id)->where('actor_type', 'system')->where('reason', "sos_snapshot:{$id}")->exists())->toBeTrue();

    // the medical data never reaches the stored idempotent response or the SMS
    expect((string) DB::table('idempotency_keys')->value('response_body'))->not->toContain('peanuts')->not->toContain('diabetes');
});

it('tells nobody without the emergency_contacts consent', function () {
    $sms = fakeSms();
    $user = sosUser(contacts: false);

    $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders(deviceToken($user)))->assertCreated();

    expect($sms->sent)->toBe([])->and(SosNotification::query()->count())->toBe(0);
});

it('replays by key, returns a recent active SOS for a new key, and creates a new one later', function () {
    fakeSms();
    $user = sosUser(contacts: false);
    $token = deviceToken($user);

    $first = $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token, 'sos-key-000001'))->assertCreated()->json('data.id');
    $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token, 'sos-key-000001'))->assertCreated()->assertJsonPath('data.id', $first);
    $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token, 'sos-key-000002'))->assertOk()->assertJsonPath('data.id', $first);

    $this->travel(11)->minutes();
    $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token, 'sos-key-000003'))->assertCreated()->assertJsonPath('data.id', fn ($id) => $id !== $first);

    expect(SosRequest::query()->count())->toBe(2);
});

it('validates the request and needs a signed-in user', function () {
    [, $token] = diaryUser();

    $this->postJson('/api/v1/app/me/sos', sosBody(['lat' => 95]), diaryHeaders($token))->assertUnprocessable();
    $this->postJson('/api/v1/app/me/sos', ['kind' => 'medical'], diaryHeaders($token))->assertUnprocessable();
    $this->postJson('/api/v1/app/me/sos', sosBody(['kind' => 'fire']), diaryHeaders($token))->assertUnprocessable();
    $this->postJson('/api/v1/app/me/sos', sosBody(), asBearer($token))->assertUnprocessable();   // no Idempotency-Key

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/app/me/sos', sosBody(), ['Idempotency-Key' => 'abcdefgh1234'])->assertUnauthorized();
});

it('never refuses an SOS outside the service area, and flags it once the boundary is known', function () {
    fakeSms();
    $user = sosUser(contacts: false);
    $token = deviceToken($user);

    // no boundary loaded yet: nothing can be flagged
    $id = $this->postJson('/api/v1/app/me/sos', sosBody(['lat' => 24.7136, 'lng' => 46.6753]), diaryHeaders($token))->assertCreated()->json('data.id');
    expect(SosRequest::query()->findOrFail($id)->outside_service_area)->toBeFalse();
    SosRequest::query()->whereKey($id)->update(['status' => 'cancelled', 'closed_at' => now()]);

    $city = madinah();
    $city->boundary = Polygon::fromArray(squareAround(24.4672, 39.6112, 0.3), 4326);
    $city->save();
    $riyadh = $this->postJson('/api/v1/app/me/sos', sosBody(['lat' => 24.7136, 'lng' => 46.6753]), diaryHeaders($token))->assertCreated()->json('data.id');
    expect(SosRequest::query()->findOrFail($riyadh)->outside_service_area)->toBeTrue();
});

it('keeps the SOS when the queue is down; the relay tells the contacts later, once each', function () {
    $sms = fakeSms();
    $user = sosUser();
    $token = deviceToken($user);

    app()->forgetInstance(OutboxDispatcher::class);
    $bus = Mockery::mock(QueueingDispatcher::class);
    $bus->shouldReceive('dispatch')->andThrow(new RuntimeException('Redis is down'));
    $real = app(Dispatcher::class);
    app()->instance(Dispatcher::class, $bus);

    $id = $this->postJson('/api/v1/app/me/sos', sosBody(), diaryHeaders($token))->assertCreated()->json('data.id');
    expect($sms->sent)->toBe([])
        ->and(OutboxMessage::query()->where('aggregate_id', $id)->value('status'))->toBe(OutboxMessage::PENDING);

    // the operator queue reads MySQL, so the SOS is already visible there
    expect(SosRequest::query()->whereKey($id)->where('status', 'open')->exists())->toBeTrue();

    app()->instance(Dispatcher::class, $real);
    app()->forgetInstance(OutboxDispatcher::class);
    $this->travel(6)->seconds();
    $this->artisan('outbox:relay')->assertSuccessful();

    expect($sms->sent)->toHaveCount(2);

    // a second delivery of the same message tells nobody again
    $message = OutboxMessage::query()->where('aggregate_id', $id)->sole();
    (new FanOutSosRequested($message->id))->handle();
    app(SosRecipients::class)->smsToContacts(SosRequest::query()->findOrFail($id), 'requested');

    expect($sms->sent)->toHaveCount(2);
});
