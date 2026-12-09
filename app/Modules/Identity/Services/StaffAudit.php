<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Every staff and role change is written to the activity log (log "staff"), with IDs and role
 * names only: never contact details (ADR-003, ADR-007).
 */
final class StaffAudit
{
    /** @param  array<string, mixed>  $properties */
    public function record(User $actor, Model $subject, string $event, array $properties = []): void
    {
        activity('staff')
            ->causedBy($actor)
            ->performedOn($subject)
            ->event($event)
            ->withProperties($properties)
            ->log($event);
    }
}
