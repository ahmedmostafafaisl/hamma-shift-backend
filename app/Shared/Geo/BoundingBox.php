<?php

declare(strict_types=1);

namespace App\Shared\Geo;

/** The box around a point used by the indexed first step of a radius search (ADR-002). */
final readonly class BoundingBox
{
    private const EARTH_RADIUS_M = 6_371_008.8;

    public function __construct(
        public float $minLatitude,
        public float $minLongitude,
        public float $maxLatitude,
        public float $maxLongitude,
    ) {}

    public static function around(GeoPoint $center, float $radiusM): self
    {
        $deltaLat = rad2deg($radiusM / self::EARTH_RADIUS_M);
        $cos = max(cos(deg2rad($center->latitude)), 1e-6);
        $deltaLng = rad2deg($radiusM / (self::EARTH_RADIUS_M * $cos));

        return new self(
            max(-90, $center->latitude - $deltaLat),
            max(-180, $center->longitude - $deltaLng),
            min(90, $center->latitude + $deltaLat),
            min(180, $center->longitude + $deltaLng),
        );
    }

    /** WKT polygon, longitude first (used with axis-order=long-lat). */
    public function toWkt(): string
    {
        $p = fn (float $lng, float $lat): string => sprintf('%.8F %.8F', $lng, $lat);

        return sprintf(
            'POLYGON((%s, %s, %s, %s, %s))',
            $p($this->minLongitude, $this->minLatitude),
            $p($this->maxLongitude, $this->minLatitude),
            $p($this->maxLongitude, $this->maxLatitude),
            $p($this->minLongitude, $this->maxLatitude),
            $p($this->minLongitude, $this->minLatitude),
        );
    }
}
