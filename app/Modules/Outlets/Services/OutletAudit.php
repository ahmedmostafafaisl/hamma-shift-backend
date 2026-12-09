<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Dashboard changes go to the activity log (log "outlets"), with field names only. */
final class OutletAudit
{
    /** @param  list<string>  $fields */
    public function record(User $actor, Model $subject, string $event, array $fields = []): void
    {
        activity('outlets')
            ->causedBy($actor)
            ->performedOn($subject)
            ->event($event)
            ->withProperties(['fields' => $fields])
            ->log($event);
    }
}
