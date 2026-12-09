<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Events\OutletPublished;
use App\Modules\Outlets\Exceptions\OutletNotReadyException;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OutletAudit;
use App\Modules\Outlets\Services\OutletReadiness;
use Illuminate\Support\Facades\DB;

/** POST /admin/outlets/{id}/publish | suspend | unpublish (decision O3). */
final readonly class ChangeOutletStatus
{
    public function __construct(
        private OutletReadiness $readiness,
        private OutletAudit $audit,
    ) {}

    public function execute(User $actor, Outlet $outlet, OutletStatus $target): Outlet
    {
        if ($target === OutletStatus::Published) {
            $missing = $this->readiness->missing($outlet);

            if ($missing !== []) {
                throw new OutletNotReadyException($missing);
            }
        }

        DB::transaction(function () use ($actor, $outlet, $target): void {
            $wasPublished = $outlet->status === OutletStatus::Published;

            $outlet->status = $target;
            if ($target === OutletStatus::Published && $outlet->published_at === null) {
                $outlet->published_at = now();
            }
            $outlet->save();

            $this->audit->record($actor, $outlet, 'outlet.'.$target->value);

            if ($target === OutletStatus::Published && ! $wasPublished) {
                event(new OutletPublished($outlet->id));
            }
        });

        return $outlet->refresh();
    }
}
