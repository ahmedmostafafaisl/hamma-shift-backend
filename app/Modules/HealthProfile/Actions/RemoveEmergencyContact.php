<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Actions;

use App\Modules\HealthProfile\Models\EmergencyContact;
use Illuminate\Support\Facades\DB;

/** DELETE /me/emergency-contacts/{id}: the remaining contacts are renumbered. */
final class RemoveEmergencyContact
{
    public function execute(EmergencyContact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $contact->delete();
            UpdateEmergencyContact::reorder(null, 0, $contact->user_id);
        });
    }
}
