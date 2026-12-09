<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Dashboard changes go to the activity log (log "nutrition"), with IDs and field names only. */
final class NutritionAudit
{
    /** @param  array<string, mixed>  $properties */
    public function record(?User $actor, Model $subject, string $event, array $properties = []): void
    {
        $log = activity('nutrition')->performedOn($subject)->event($event)->withProperties($properties);

        if ($actor !== null) {
            $log->causedBy($actor);
        }

        $log->log($event);
    }
}
