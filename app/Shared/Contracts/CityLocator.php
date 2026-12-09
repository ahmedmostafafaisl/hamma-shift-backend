<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Geo\GeoPoint;

/**
 * Which city and zones a point is in (implemented by the Geography module). Other modules call
 * this instead of querying geography tables (ADR-001).
 */
interface CityLocator
{
    /** @return array{city_id: string|null, zone_ids: list<string>} zones smallest first */
    public function locate(GeoPoint $point): array;
}
