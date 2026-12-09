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

    public function isActiveCity(string $cityId): bool;

    /** ID of the active city with this ULID or slug, or null. */
    public function activeCityId(string $idOrSlug): ?string;

    /** True when the point is inside the city's boundary, or the city has no boundary yet. */
    public function cityContains(string $cityId, GeoPoint $point): bool;
}
