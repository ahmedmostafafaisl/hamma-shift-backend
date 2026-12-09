<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Enums\OutletBadge;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Models\OutletBadgeGrant;
use App\Modules\Outlets\Services\OutletAudit;
use Illuminate\Support\Facades\DB;

/** PUT / DELETE /admin/outlets/{id}/badges/{badge} (decision O4). */
final readonly class ManageOutletBadge
{
    public function __construct(private OutletAudit $audit) {}

    public function grant(User $actor, Outlet $outlet, OutletBadge $badge, ?string $note): void
    {
        DB::transaction(function () use ($actor, $outlet, $badge, $note): void {
            OutletBadgeGrant::query()->where('outlet_id', $outlet->id)->where('badge', $badge->value)->delete();
            OutletBadgeGrant::query()->create([
                'outlet_id' => $outlet->id,
                'badge' => $badge,
                'granted_by' => $actor->id,
                'granted_at' => now(),
                'note' => $note,
            ]);
            $this->audit->record($actor, $outlet, 'outlet.badge_granted', [$badge->value]);
        });
    }

    public function revoke(User $actor, Outlet $outlet, OutletBadge $badge): void
    {
        DB::transaction(function () use ($actor, $outlet, $badge): void {
            OutletBadgeGrant::query()->where('outlet_id', $outlet->id)->where('badge', $badge->value)->delete();
            $this->audit->record($actor, $outlet, 'outlet.badge_revoked', [$badge->value]);
        });
    }
}
