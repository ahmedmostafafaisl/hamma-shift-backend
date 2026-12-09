<?php

declare(strict_types=1);

namespace App\Shared\Geo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;

/**
 * ADR-002 two-step radius search on a POINT SRID 4326 column with a spatial index:
 * 1. MBRContains with the bounding box (uses the spatial index);
 * 2. exact ST_Distance_Sphere, filtered by the radius and sorted nearest first.
 * Adds a `distance_m` column to the results.
 */
final class RadiusSearch
{
    public const MAX_RADIUS_M = 10_000;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $column, GeoPoint $center, int $radiusM): Builder
    {
        $radiusM = max(1, min($radiusM, self::MAX_RADIUS_M));
        $box = BoundingBox::around($center, $radiusM);
        $table = $query->getModel()->getTable();
        $qualified = "`{$table}`.`{$column}`";
        $point = sprintf("ST_GeomFromText('POINT(%.8F %.8F)', %d, 'axis-order=long-lat')", $center->longitude, $center->latitude, GeoPoint::SRID);
        $distance = "ST_Distance_Sphere({$qualified}, {$point})";

        if ($query->getQuery()->columns === null) {
            $query->select("{$table}.*");
        }

        // Only the table and column names (from code, never input) are interpolated; values are bound
        // or formatted as numbers, hence the literal-string ignores below.
        /** @phpstan-ignore argument.type */
        $inBox = new Expression("MBRContains(ST_GeomFromText(?, ?, 'axis-order=long-lat'), {$qualified})");
        /** @phpstan-ignore argument.type */
        $withinRadius = new Expression("{$distance} <= ?");
        /** @phpstan-ignore argument.type */
        $distanceColumn = new Expression("ROUND({$distance}) AS distance_m");

        return $query
            ->whereRaw($inBox, [$box->toWkt(), GeoPoint::SRID])
            ->whereRaw($withinRadius, [$radiusM])
            ->addSelect($distanceColumn)
            ->orderBy('distance_m');
    }
}
