<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Actions;

use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Exceptions\ConsentRequiredException;
use App\Modules\HealthProfile\Exceptions\EmergencyContactLimitException;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Propaganistas\LaravelPhone\PhoneNumber;

/** POST /me/emergency-contacts: needs the emergency_contacts consent; at most 5 (H6). */
final class AddEmergencyContact
{
    public function execute(User $user, string $name, string $phone, Relationship $relationship): EmergencyContact
    {
        if (! $user->hasConsent(ConsentPurpose::EmergencyContacts)) {
            throw new ConsentRequiredException(ConsentPurpose::EmergencyContacts);
        }

        return DB::transaction(function () use ($user, $name, $phone, $relationship): EmergencyContact {
            // Serialises concurrent adds for this user so the limit holds.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $count = EmergencyContact::query()->where('user_id', $user->id)->count();

            if ($count >= EmergencyContact::MAX_PER_USER) {
                throw new EmergencyContactLimitException;
            }

            return EmergencyContact::query()->create([
                'user_id' => $user->id,
                'name' => $name,
                'phone' => (new PhoneNumber(trim($phone), 'SA'))->formatE164(),
                'relationship' => $relationship,
                'position' => $count + 1,
            ]);
        });
    }
}
