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
