<?php

declare(strict_types=1);

namespace App\Modules\Geography\Services;

use App\Modules\Geography\Models\City;
use App\Shared\Geo\GeoPoint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Geometry;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Objects\Polygon;
use Throwable;

/**
 * Dashboard geometry rules (docs/api/geography.md §4). Each check returns a translation key of
 * geography::validation, or null when the input is fine.
 */
final class GeometryValidator
{
    public const MAX_POINTS = 5000;

    /** GeoJSON Polygon or MultiPolygon → MultiPolygon (decision G6), or null when unparsable. */
    public function parseArea(mixed $geoJson): ?MultiPolygon
    {
        if (! is_array($geoJson) || ! in_array($geoJson['type'] ?? null, ['Polygon', 'MultiPolygon'], true)) {
            return null;
        }

        try {
            $geometry = Geometry::fromArray($geoJson, GeoPoint::SRID);
        } catch (Throwable) {
            return null;
        }

        return match (true) {
            $geometry instanceof MultiPolygon => $geometry,
            $geometry instanceof Polygon => new MultiPolygon([$geometry], GeoPoint::SRID),
            default => null,
        };
    }

    /** GeoJSON Polygon → Polygon (city boundary), or null when unparsable. */
    public function parsePolygon(mixed $geoJson): ?Polygon
    {
        if (! is_array($geoJson) || ($geoJson['type'] ?? null) !== 'Polygon') {
            return null;
        }

        try {
            $geometry = Geometry::fromArray($geoJson, GeoPoint::SRID);
        } catch (Throwable) {
            return null;
        }

        return $geometry instanceof Polygon ? $geometry : null;
    }

    public function checkShape(Geometry $geometry, ?City $city): ?string
    {
        $points = $this->points($geometry->getCoordinates());

        if (count($points) > self::MAX_POINTS) {
            return 'geometry_too_many_points';
        }

        foreach ($points as [$lng, $lat]) {
            if (! (new GeoPoint($lat, $lng))->isInSaudiArabia()) {
                return 'outside_saudi_arabia';
            }
        }

        try {
            $valid = DB::selectOne("SELECT ST_IsValid(ST_GeomFromText(?, ?, 'axis-order=long-lat')) AS v", [$geometry->toWkt(), GeoPoint::SRID]);
        } catch (QueryException) {
            return 'geometry_self_intersecting';
        }

        if ((int) ($valid->v ?? 0) !== 1) {
            return 'geometry_self_intersecting';
        }

        return $this->insideCity($geometry->toWkt(), $city) ? null : 'outside_city';
    }

    public function checkPoint(GeoPoint $point, ?City $city): ?string
    {
        if (! $point->isInSaudiArabia()) {
            return 'outside_saudi_arabia';
        }

        return $this->insideCity(sprintf('POINT(%.8F %.8F)', $point->longitude, $point->latitude), $city) ? null : 'outside_city';
    }

    private function insideCity(string $wkt, ?City $city): bool
    {
        if ($city === null || $city->boundary === null) {
            return true;
        }

        $row = DB::selectOne(
            "SELECT ST_Within(ST_GeomFromText(?, ?, 'axis-order=long-lat'), boundary) AS v FROM cities WHERE id = ?",
            [$wkt, GeoPoint::SRID, $city->id],
        );

        return (int) ($row->v ?? 0) === 1;
    }

    /**
     * Flattens nested GeoJSON coordinates into [lng, lat] pairs.
     *
     * @param  array<mixed>  $coordinates
     * @return list<array{0: float, 1: float}>
     */
    private function points(array $coordinates): array
    {
        if (isset($coordinates[0], $coordinates[1]) && is_numeric($coordinates[0]) && is_numeric($coordinates[1])) {
            return [[(float) $coordinates[0], (float) $coordinates[1]]];
        }

        $points = [];
        foreach ($coordinates as $part) {
            if (is_array($part)) {
                array_push($points, ...$this->points($part));
            }
        }

        return $points;
    }
}
