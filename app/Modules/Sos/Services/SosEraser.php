<?php

declare(strict_types=1);

namespace App\Modules\Sos\Services;

use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\UserDataEraser;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * Decision S9 / ADR-007 step 4: SOS records may have to be kept as incident records, so account
 * deletion detaches them from the person instead of deleting them. Idempotent.
 */
final class SosEraser implements UserDataEraser
{
    public function erase(string $userId): void
    {
        SosRequest::query()->where('user_id', $userId)->each(function (SosRequest $sos): void {
            SosLocation::query()->where('sos_id', $sos->id)->delete();
            SosNotification::query()->where('sos_id', $sos->id)->update(['recipient_id' => null]);

            $sos->forceFill([
                'user_id' => null,
                'name' => null,
                'phone' => null,
                'note' => null,
                'medical_snapshot' => null,
                // about 1 km: enough to describe the incident, not to point at a home
                'location' => new Point(round($sos->location->latitude, 2), round($sos->location->longitude, 2), $sos->location->srid),
            ])->save();
        });
    }
}
