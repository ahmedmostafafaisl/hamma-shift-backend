<?php

declare(strict_types=1);

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Enums\OutletBadge;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Models\OutletBadgeGrant;
use App\Modules\Outlets\Services\OutletSearchIndexer;
use MatanYadaev\EloquentSpatial\Objects\Point;

/*
 * Outlet test data. Names are fictional; points are around the Prophet's Mosque (24.4672, 39.6112).
 */

function makeOutlet(array $overrides = [], bool $healthy = false): Outlet
{
    $outlet = Outlet::query()->create($overrides + [
        'category' => 'cafe',
        'name' => ['ar' => 'مقهى تجريبي', 'en' => 'Demo Cafe'],
        'status' => OutletStatus::Published,
        'published_at' => now(),
    ]);

    if ($healthy) {
        OutletBadgeGrant::query()->create(['outlet_id' => $outlet->id, 'badge' => OutletBadge::HealthyChoice, 'granted_at' => now()]);
    }

    app(OutletSearchIndexer::class)->rebuild($outlet);

    return $outlet->refresh();
}

/** @param  list<array{0: int, 1: string, 2: string}>  $hours  [day, opens, closes]; default open all day */
function makeBranch(Outlet $outlet, float $lat, float $lng, array $overrides = [], array $hours = []): Branch
{
    $branch = Branch::query()->create($overrides + [
        'outlet_id' => $outlet->id,
        'city_id' => madinah()->id,
        'name' => ['ar' => 'فرع', 'en' => 'Branch'],
        'address' => ['ar' => 'عنوان', 'en' => 'Address'],
        'location' => new Point($lat, $lng, 4326),
        'is_open_24h' => $hours === [],
        'status' => BranchStatus::Active,
    ]);

    foreach ($hours as [$day, $opens, $closes]) {
        BranchHour::query()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => $opens, 'closes_at' => $closes]);
    }

    app(OutletSearchIndexer::class)->rebuild($outlet);

    return $branch;
}
