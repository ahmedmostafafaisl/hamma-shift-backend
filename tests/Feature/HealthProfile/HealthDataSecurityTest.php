<?php

declare(strict_types=1);

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Health\HealthAccessLog;
use App\Shared\Health\HealthEncrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function freshHealthEncrypter(): HealthEncrypter
{
    app()->forgetInstance(HealthEncrypter::class);

    return app(HealthEncrypter::class);
}

it('erases a user\'s health data through the tagged eraser, idempotently', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    HealthProfile::query()->create(['user_id' => $user->id, 'weight_kg' => 70.0]);
    EmergencyContact::factory()->create(['user_id' => $user->id]);

    foreach ([1, 2] as $_) {
        foreach (app()->tagged(UserDataEraser::TAG) as $eraser) {
            $eraser->erase($user->id);
        }
    }

    expect(HealthProfile::query()->count())->toBe(0)
        ->and(EmergencyContact::query()->count())->toBe(0)
        ->and(HealthAccessLog::query()->where('actor_type', 'system')->where('reason', 'account_deletion')->count())->toBe(1);
});

it('rotates the health key with health:reencrypt', function () {
    $user = User::factory()->create();
    HealthProfile::query()->create(['user_id' => $user->id, 'weight_kg' => 70.5, 'conditions' => ['codes' => ['asthma'], 'other' => null]]);
    $before = DB::table('health_profiles')->value('weight_kg');

    $oldKey = config('health.key');
    $newKey = 'base64:'.base64_encode(random_bytes(32));
    config(['health.key' => $newKey, 'health.previous_keys' => [$oldKey]]);
    freshHealthEncrypter();

    $this->artisan('health:reencrypt')->assertSuccessful();

    config(['health.previous_keys' => []]);
    $encrypter = freshHealthEncrypter();
    $after = DB::table('health_profiles')->value('weight_kg');

    expect($after)->not->toBe($before)
        ->and($encrypter->decrypt($after))->toBe('70.5')
        ->and(HealthProfile::query()->sole()->conditions)->toBe(['codes' => ['asthma'], 'other' => null]);
});

it('refuses to work without a health key', function () {
    config(['health.key' => null]);

    expect(fn () => freshHealthEncrypter()->encrypt('x'))->toThrow(RuntimeException::class, 'HEALTH_DATA_KEY is not set');
});

it('generates a health key for local development', function () {
    $this->artisan('health:key', ['--show' => true])->expectsOutputToContain('base64:')->assertSuccessful();
});
