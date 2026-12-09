<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the three health consents, not the terms', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/app/me/consents', asBearer(deviceToken($user)))
        ->assertOk()
        ->assertJsonPath('data.*.purpose', ['health_profile', 'sos_share', 'emergency_contacts'])
        ->assertJsonPath('data.0.granted', false)
        ->assertJsonPath('data.0.current_version', '2026-12-01');
});

it('grants a consent once per version', function () {
    $user = User::factory()->create();
    $token = deviceToken($user);

    foreach ([1, 2] as $_) {
        $this->putJson('/api/v1/app/me/consents/sos_share', ['policy_version' => '2026-12-01'], asBearer($token))
            ->assertOk()
            ->assertJsonPath('data.granted', true)
            ->assertJsonPath('data.policy_version', '2026-12-01');
    }

    expect(Consent::query()->where('user_id', $user->id)->where('purpose', 'sos_share')->count())->toBe(1);
});

it('refuses an outdated text version', function () {
    $user = User::factory()->create();

    $this->putJson('/api/v1/app/me/consents/health_profile', ['policy_version' => '2025-01-01'], asBearer(deviceToken($user)))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'CONSENT_VERSION_OUTDATED')
        ->assertJsonPath('error.details.current_version', '2026-12-01');
});

it('keeps a grant valid when the text changes, and replaces it when the user agrees again', function () {
    $user = User::factory()->create();
    $token = deviceToken($user);
    $this->putJson('/api/v1/app/me/consents/health_profile', ['policy_version' => '2026-12-01'], asBearer($token));

    config(['identity.consent_versions.health_profile' => '2027-01-01']);

    $this->getJson('/api/v1/app/me/consents', asBearer($token))
        ->assertJsonPath('data.0.granted', true)
        ->assertJsonPath('data.0.policy_version', '2026-12-01')
        ->assertJsonPath('data.0.current_version', '2027-01-01');

    $this->putJson('/api/v1/app/me/consents/health_profile', ['policy_version' => '2027-01-01'], asBearer($token))->assertOk();

    $rows = Consent::query()->where('user_id', $user->id)->where('purpose', 'health_profile')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->replaced_at)->not->toBeNull()
        ->and($rows[0]->withdrawn_at)->toBeNull()
        ->and($rows[1]->policy_version)->toBe('2027-01-01');
});

it('withdraws a consent and keeps the history', function () {
    $user = User::factory()->create();
    $token = deviceToken($user);
    $this->putJson('/api/v1/app/me/consents/sos_share', ['policy_version' => '2026-12-01'], asBearer($token));

    $this->deleteJson('/api/v1/app/me/consents/sos_share', [], asBearer($token))->assertNoContent();
    $this->deleteJson('/api/v1/app/me/consents/sos_share', [], asBearer($token))->assertNoContent();

    expect(Consent::query()->where('purpose', 'sos_share')->sole()->withdrawn_at)->not->toBeNull();
    $this->getJson('/api/v1/app/me/consents', asBearer($token))->assertJsonPath('data.1.granted', false);
});

it('does not manage the terms or unknown purposes here', function (string $purpose) {
    $user = User::factory()->create();

    $this->putJson("/api/v1/app/me/consents/{$purpose}", ['policy_version' => '2026-12-01'], asBearer(deviceToken($user)))->assertNotFound();
})->with(['terms_privacy', 'marketing']);
