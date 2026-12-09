<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Actions;

use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Exceptions\ConsentRequiredException;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Propaganistas\LaravelPhone\PhoneNumber;

/** PATCH /me/emergency-contacts/{id}: edit, or move to another position (others shift). */
final class UpdateEmergencyContact
{
    /** @param  array{name?: string, phone?: string, relationship?: string, position?: int}  $data */
    public function execute(User $user, EmergencyContact $contact, array $data): EmergencyContact
    {
        if (! $user->hasConsent(ConsentPurpose::EmergencyContacts)) {
            throw new ConsentRequiredException(ConsentPurpose::EmergencyContacts);
        }

        return DB::transaction(function () use ($contact, $data): EmergencyContact {
            if (isset($data['name'])) {
                $contact->name = $data['name'];
            }

            if (isset($data['phone'])) {
                $contact->phone = (new PhoneNumber(trim($data['phone']), 'SA'))->formatE164();
            }

            if (isset($data['relationship'])) {
                $contact->relationship = Relationship::from($data['relationship']);
            }

            $contact->save();

            if (isset($data['position'])) {
                self::reorder($contact, $data['position']);
            }

            return $contact->refresh();
        });
    }

    /** Puts the contact at $position (1-based) and renumbers the others 1..n. */
    public static function reorder(?EmergencyContact $moved, int $position, ?string $userId = null): void
    {
        $userId ??= $moved?->user_id;
        $others = EmergencyContact::query()
            ->where('user_id', $userId)
            ->when($moved !== null, fn ($q) => $q->whereKeyNot($moved?->id))
            ->orderBy('position')
            ->lockForUpdate()
            ->get()
            ->all();

        if ($moved !== null) {
            array_splice($others, max(0, min($position - 1, count($others))), 0, [$moved]);
        }

        foreach (array_values($others) as $index => $contact) {
            if ($contact->position !== $index + 1) {
                $contact->forceFill(['position' => $index + 1])->save();
            }
        }
    }
}
