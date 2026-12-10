<?php

declare(strict_types=1);

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Contracts\SmsSender;

/*
 * SOS test helpers.
 */

/** Records SMS; phones in $failNext fail once (like a gateway timeout). */
final class FakeSms implements SmsSender
{
    /** @var list<array{phone: string, message: string}> */
    public array $sent = [];

    /** @var list<string> */
    public array $failNext = [];

    public function send(string $phone, string $message): void
    {
        $i = array_search($phone, $this->failNext, true);

        if ($i !== false) {
            unset($this->failNext[$i]);
            $this->failNext = array_values($this->failNext);

            throw new RuntimeException('Gateway timeout');
        }

        $this->sent[] = ['phone' => $phone, 'message' => $message];
    }
}

function fakeSms(): FakeSms
{
    $fake = new FakeSms;
    app()->instance(SmsSender::class, $fake);

    return $fake;
}

/** A user with two emergency contacts and, optionally, the SOS consents and a health profile. */
function sosUser(bool $contacts = true, bool $medical = false, array $attributes = []): User
{
    $user = User::factory()->create($attributes + ['name' => 'Aisha Rahman', 'preferred_locale' => 'en']);

    if ($contacts) {
        grantConsent($user, ConsentPurpose::EmergencyContacts);
        EmergencyContact::query()->create(['user_id' => $user->id, 'name' => 'Omar', 'phone' => '+966500000001', 'relationship' => 'spouse', 'position' => 1]);
        EmergencyContact::query()->create(['user_id' => $user->id, 'name' => 'Sara', 'phone' => '+966500000002', 'relationship' => 'sibling', 'position' => 2]);
    }

    if ($medical) {
        grantConsent($user, ConsentPurpose::HealthProfile);
        grantConsent($user, ConsentPurpose::SosShare);
        HealthProfile::query()->create([
            'user_id' => $user->id, 'birth_year' => 1960, 'sex' => 'female',
            'conditions' => ['codes' => ['diabetes_type_2'], 'other' => null],
            'allergies' => ['codes' => ['peanuts'], 'other' => null],
            'medications' => [['name' => 'Metformin', 'dose' => '500 mg']],
        ]);
    }

    return $user;
}

/** @return array<string, float|int|string> */
function sosBody(array $overrides = []): array
{
    return $overrides + ['lat' => 24.4672, 'lng' => 39.6112, 'accuracy_m' => 15, 'kind' => 'medical'];
}
