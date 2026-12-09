<?php

declare(strict_types=1);

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function addContact(string $token, array $overrides = []): TestResponse
{
    return test()->postJson('/api/v1/app/me/emergency-contacts', $overrides + [
        'name' => 'فاطمة', 'phone' => '0551234567', 'relationship' => 'spouse',
    ], asBearer($token));
}

it('needs the emergency_contacts consent', function () {
    $user = User::factory()->create();

    addContact(deviceToken($user))
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'CONSENT_REQUIRED')
        ->assertJsonPath('error.details.purpose', 'emergency_contacts');
});

it('adds a contact with a normalised phone, stored encrypted', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);

    addContact(deviceToken($user))
        ->assertCreated()
        ->assertJsonPath('data.name', 'فاطمة')
        ->assertJsonPath('data.phone', '+966551234567')
        ->assertJsonPath('data.position', 1);

    $raw = DB::table('emergency_contacts')->first();
    expect($raw->phone)->not->toContain('551234567')->and($raw->name)->not->toContain('فاطمة');
});

it('accepts international numbers', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);

    addContact(deviceToken($user), ['phone' => '+201001234567'])->assertCreated()->assertJsonPath('data.phone', '+201001234567');
});

it('allows at most five contacts', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);
    $token = deviceToken($user);

    foreach (range(1, 5) as $i) {
        addContact($token)->assertCreated()->assertJsonPath('data.position', $i);
    }

    addContact($token)->assertStatus(422)->assertJsonPath('error.code', 'EMERGENCY_CONTACT_LIMIT');
});

it('validates the contact', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);

    addContact(deviceToken($user), ['phone' => '123', 'relationship' => 'boss', 'name' => ''])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['phone', 'relationship', 'name']]]);
});

it('lists, edits and reorders contacts', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);
    $token = deviceToken($user);
    $first = addContact($token, ['name' => 'A'])->json('data.id');
    addContact($token, ['name' => 'B']);
    $third = addContact($token, ['name' => 'C'])->json('data.id');

    $this->patchJson("/api/v1/app/me/emergency-contacts/{$third}", ['position' => 1, 'relationship' => 'parent'], asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.position', 1)
        ->assertJsonPath('data.relationship', 'parent');

    $this->getJson('/api/v1/app/me/emergency-contacts', asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.*.name', ['C', 'A', 'B'])
        ->assertJsonPath('data.*.position', [1, 2, 3]);

    $this->deleteJson("/api/v1/app/me/emergency-contacts/{$first}", [], asBearer($token))->assertNoContent();
    $this->getJson('/api/v1/app/me/emergency-contacts', asBearer($token))->assertJsonPath('data.*.position', [1, 2]);
});

it('answers 404 for someone else\'s contact, even to a super admin', function () {
    $owner = User::factory()->create();
    $contact = EmergencyContact::factory()->create(['user_id' => $owner->id]);

    $other = User::factory()->create();
    grantConsent($other, ConsentPurpose::EmergencyContacts);
    $super = User::factory()->create();
    $super->assignRole('super_admin');
    grantConsent($super, ConsentPurpose::EmergencyContacts);

    foreach ([$other, $super] as $intruder) {
        $token = deviceToken($intruder);
        $this->patchJson("/api/v1/app/me/emergency-contacts/{$contact->id}", ['name' => 'X'], asBearer($token))->assertNotFound();
        $this->deleteJson("/api/v1/app/me/emergency-contacts/{$contact->id}", [], asBearer($token))->assertNotFound();
    }

    expect($contact->fresh()?->name)->not->toBe('X');
});

it('deletes every contact when the consent is withdrawn', function () {
    $user = User::factory()->create();
    grantConsent($user, ConsentPurpose::EmergencyContacts);
    $token = deviceToken($user);
    addContact($token);
    addContact($token);

    $this->deleteJson('/api/v1/app/me/consents/emergency_contacts', [], asBearer($token))->assertNoContent();

    expect(EmergencyContact::query()->count())->toBe(0);
});
