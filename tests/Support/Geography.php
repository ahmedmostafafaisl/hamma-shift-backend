<?php

declare(strict_types=1);

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

/*
 * Synthetic shapes around central Madinah (decision G11: no real shapes are invented).
 * GeoJSON order is [longitude, latitude].
 */

/** @return array{type: string, coordinates: list<list<list<float>>>} square of half-size $d degrees */
function squareAround(float $lat, float $lng, float $d): array
{
    return ['type' => 'Polygon', 'coordinates' => [[
        [$lng - $d, $lat - $d], [$lng + $d, $lat - $d], [$lng + $d, $lat + $d], [$lng - $d, $lat + $d], [$lng - $d, $lat - $d],
    ]]];
}

function madinah(): City
{
    return City::query()->where('slug', 'madinah')->sole();
}

function makeZone(array $overrides = [], float $d = 0.01): Zone
{
    $polygon = Polygon::fromArray(squareAround(24.4672, 39.6112, $d), 4326);

    $zone = Zone::query()->create($overrides + [
        'city_id' => madinah()->id,
        'type' => 'district',
        'name' => ['ar' => 'منطقة '.$d, 'en' => 'Zone '.$d],
        'area' => new MultiPolygon([$polygon], 4326),
        'is_active' => true,
    ]);
    DB::update('UPDATE zones SET area_m2 = ROUND(ST_Area(area)) WHERE id = ?', [$zone->id]);

    return $zone->refresh();
}

function makePoi(float $lat, float $lng, array $overrides = []): PointOfInterest
{
    return PointOfInterest::query()->create($overrides + [
        'city_id' => madinah()->id,
        'type' => 'mosque',
        'name' => ['ar' => 'مسجد', 'en' => 'Mosque'],
        'location' => new Point($lat, $lng, 4326),
        'is_active' => true,
    ]);
}
