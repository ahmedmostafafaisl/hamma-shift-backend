<?php

declare(strict_types=1);

namespace App\Modules\Geography\Actions;

use App\Modules\Geography\Exceptions\CityNotEmptyException;
use App\Modules\Geography\Models\City;
use App\Modules\Geography\Services\GeographyAudit;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** DELETE /admin/cities/{id}: only when it has no zones or points of interest left. */
final readonly class DeleteCity
{
    public function __construct(
        private GeographyAudit $audit,
        private GeographyCache $cache,
    ) {}

    public function execute(User $actor, City $city): void
    {
        DB::transaction(function () use ($actor, $city): void {
            if ($city->zones()->exists() || $city->pointsOfInterest()->exists()) {
                throw new CityNotEmptyException;
            }

            $city->delete();
            $this->audit->record($actor, $city, 'city.deleted');
        });

        $this->cache->flush();
    }
}
