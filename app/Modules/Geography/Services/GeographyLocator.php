<?php

declare(strict_types=1);

namespace App\Modules\Geography\Services;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\Zone;
use App\Shared\Contracts\CityLocator;
use App\Shared\Geo\GeoPoint;

/**
 * Which city and zones contain a point. The city is the active city whose boundary contains the
 * point; when no boundary matches, the city of the smallest containing zone.
 */
final class GeographyLocator implements CityLocator
{
    public function locate(GeoPoint $point): array
    {
        $zones = $this->zones($point);
        $city = City::query()
            ->where('is_active', true)
            ->whereNotNull('boundary')
            ->whereContains('boundary', $point->toPoint())
            ->value('id');

        return [
            'city_id' => is_string($city) ? $city : ($zones[0]->city_id ?? null),
            'zone_ids' => array_map(fn (Zone $zone): string => $zone->id, $zones),
        ];
    }

    public function isActiveCity(string $cityId): bool
    {
        return City::query()->whereKey($cityId)->where('is_active', true)->exists();
    }

    public function activeCityId(string $idOrSlug): ?string
    {
        $id = City::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereKey($idOrSlug)->orWhere('slug', $idOrSlug))
            ->value('id');

        return is_string($id) ? $id : null;
    }

    public function cityContains(string $cityId, GeoPoint $point): bool
    {
        $city = City::query()->find($cityId);

        if ($city === null) {
            return false;
        }

        return $city->boundary === null
            || City::query()->whereKey($cityId)->whereContains('boundary', $point->toPoint())->exists();
    }

    /** @return list<Zone> active zones containing the point, smallest first (decision G7) */
    public function zones(GeoPoint $point): array
    {
        return array_values(Zone::query()
            ->where('is_active', true)
            ->whereContains('area', $point->toPoint())
            ->whereHas('city', fn ($q) => $q->where('is_active', true))
            ->orderBy('area_m2')
            ->get()
            ->all());
    }
}
