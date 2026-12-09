<?php

declare(strict_types=1);

use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Health\HealthAccessLog;
use App\Shared\Health\HealthEncrypter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function fullProfile(array $overrides = []): array
{
    return $overrides + [
        'birth_year' => 1975,
        'sex' => 'male',
        'weight_kg' => 82.5,
        'height_cm' => 171,
        'conditions' => ['codes' => ['diabetes_type_2', 'hypertension'], 'other' => 'ضعف النظر'],
        'allergies' => ['codes' => ['peanuts'], 'other' => null],
        'medications' => [['name' => 'Metformin', 'dose' => '500 mg']],
        'diet_goal' => 'lose_weight',
        'activity_level' => 'light',
    ];
}

it('serves the catalogue in Arabic by default and in English on request', function () {
    $this->getJson('/api/v1/app/health/catalog', ['Accept-Language' => ''])
        ->assertOk()
        ->assertJsonFragment(['code' => 'diabetes_type_2', 'label' => 'السكري من النوع الثاني'])
        ->assertJsonCount(14, 'data.allergens');

    $this->getJson('/api/v1/app/health/catalog', ['Accept-Language' => 'en'])
        ->assertJsonFragment(['code' => 'peanuts', 'label' => 'Peanuts']);
});

it('requires authentication', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/app/me/health-profile'],
    ['PUT', '/api/v1/app/me/health-profile'],
    ['DELETE', '/api/v1/app/me/health-profile'],
    ['GET', '/api/v1/app/me/emergency-contacts'],
]);

it('returns an empty profile with the consent status and never caches it', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/app/me/health-profile', asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.weight_kg', null)
        ->assertJsonPath('data.bmi', null)
        ->assertJsonPath('data.consents', ['health_profile' => false, 'sos_share' => false, 'emergency_contacts' => false])
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('saves birth year and sex without the health consent (H7)', function () {
    $user = User::factory()->create();

    $this->putJson('/api/v1/app/me/health-profile', ['birth_year' => 1980, 'sex' => 'female'], asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.birth_year', 1980)
        ->assertJsonPath('data.sex', 'female');
});

it('refuses health fields without the health_profile consent', function () {
    $user = User::factory()->create();

    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer(deviceToken($user)))
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'CONSENT_REQUIRED')
        ->assertJsonPath('error.details.purpose', 'health_profile');

    expect(HealthProfile::query()->count())->toBe(0);
});

it('saves the full profile with a computed BMI', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);

    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.weight_kg', 82.5)
        ->assertJsonPath('data.bmi', 28.2)
        ->assertJsonPath('data.bmi_category', 'overweight')
        ->assertJsonPath('data.conditions', ['codes' => ['diabetes_type_2', 'hypertension'], 'other' => 'ضعف النظر'])
        ->assertJsonPath('data.medications', [['name' => 'Metformin', 'dose' => '500 mg']])
        ->assertJsonPath('data.consents.health_profile', true);

    expect(HealthAccessLog::query()->where('subject_user_id', $user->id)->where('action', 'update')->count())->toBe(1);
});

it('stores health fields encrypted with the health key, not APP_KEY', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer(deviceToken($user)))->assertOk();

    $raw = DB::table('health_profiles')->where('user_id', $user->id)->first();

    foreach (['weight_kg', 'conditions', 'medications', 'diet_goal'] as $column) {
        expect($raw->{$column})->not->toContain('82.5')->not->toContain('diabetes')->not->toContain('Metformin');
        expect(fn () => Crypt::decryptString($raw->{$column}))->toThrow(DecryptException::class);
    }

    expect(app(HealthEncrypter::class)->decrypt($raw->weight_kg))->toBe('82.5')
        ->and($raw->birth_year)->toBe(1975);
});

it('replaces the whole profile: omitted fields are cleared', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    $token = deviceToken($user);
    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer($token));

    $response = $this->putJson('/api/v1/app/me/health-profile', ['weight_kg' => 80], asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.conditions', null)
        ->assertJsonPath('data.birth_year', null);

    expect($response->json('data.weight_kg'))->toEqual(80);
});

it('validates ranges, codes and shapes', function (array $body, string $field) {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);

    $this->putJson('/api/v1/app/me/health-profile', $body, asBearer(deviceToken($user)))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'weight too high' => [['weight_kg' => 500], 'weight_kg'],
    'two decimals' => [['weight_kg' => 70.25], 'weight_kg'],
    'height too low' => [['height_cm' => 50], 'height_cm'],
    'unknown condition' => [['conditions' => ['codes' => ['flu']]], 'conditions.codes.0'],
    'extra key' => [['allergies' => ['codes' => [], 'severity' => 'high']], 'allergies'],
    'medication without name' => [['medications' => [['dose' => '1']]], 'medications.0.name'],
    'unknown sex' => [['sex' => 'other'], 'sex'],
    'future birth year' => [['birth_year' => 2030], 'birth_year'],
]);

it('gives no BMI for under-18s', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);

    $this->putJson('/api/v1/app/me/health-profile', ['birth_year' => (int) now()->year - 12, 'weight_kg' => 40, 'height_cm' => 150], asBearer(deviceToken($user)))
        ->assertJsonPath('data.bmi', null);
});

it('deletes the profile', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    $token = deviceToken($user);
    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer($token));

    $this->deleteJson('/api/v1/app/me/health-profile', [], asBearer($token))->assertNoContent();

    expect(HealthProfile::query()->count())->toBe(0)
        ->and(HealthAccessLog::query()->where('action', 'delete')->count())->toBe(1);
});

it('deletes health fields at once when the consent is withdrawn, keeping birth year and sex', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    $token = deviceToken($user);
    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer($token));

    $this->deleteJson('/api/v1/app/me/consents/health_profile', [], asBearer($token))->assertNoContent();

    $raw = DB::table('health_profiles')->where('user_id', $user->id)->first();
    expect($raw->weight_kg)->toBeNull()
        ->and($raw->conditions)->toBeNull()
        ->and($raw->medications)->toBeNull()
        ->and($raw->birth_year)->toBe(1975)
        ->and($raw->sex)->toBe('male');

    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer($token))->assertStatus(403);
});

it('keeps the access log append-only', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::HealthProfile);
    $this->putJson('/api/v1/app/me/health-profile', fullProfile(), asBearer(deviceToken($user)));
    $log = HealthAccessLog::query()->sole();

    expect(fn () => $log->update(['action' => 'read']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});
