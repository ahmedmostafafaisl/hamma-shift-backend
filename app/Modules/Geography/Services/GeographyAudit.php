<?php

declare(strict_types=1);

namespace App\Modules\Geography\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Dashboard changes go to the activity log (log "geography"): names of changed fields only, never geometry. */
final class GeographyAudit
{
    /** @param  list<string>  $fields */
    public function record(User $actor, Model $subject, string $event, array $fields = []): void
    {
        activity('geography')
            ->causedBy($actor)
            ->performedOn($subject)
            ->event($event)
            ->withProperties(['fields' => array_values($fields)])
            ->log($event);
    }
}
