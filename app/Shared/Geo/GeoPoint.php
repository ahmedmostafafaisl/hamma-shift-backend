<?php

declare(strict_types=1);

namespace App\Shared\Geo;

use InvalidArgumentException;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * ADR-002: the one place that knows coordinate order. API input and output use {lat, lng};
 * GeoJSON uses [lng, lat]; MySQL SRID 4326 is latitude-first but the spatial package writes WKT
 * with axis-order=long-lat. Every module goes through this class instead of building points itself.
 */
final readonly class GeoPoint
{
    public const SRID = 4326;

    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new InvalidArgumentException('Coordinates out of range.');
        }
    }

    public static function fromPoint(Point $point): self
    {
        return new self($point->latitude, $point->longitude);
    }

    public function toPoint(): Point
    {
        return new Point($this->latitude, $this->longitude, self::SRID);
    }

    /** @return array{lat: float, lng: float} */
    public function toArray(): array
    {
        return ['lat' => round($this->latitude, 7), 'lng' => round($this->longitude, 7)];
    }

    /** Inside Saudi Arabia's bounding box (latitude 16–33, longitude 34–56). */
    public function isInSaudiArabia(): bool
    {
        return $this->latitude >= 16 && $this->latitude <= 33 && $this->longitude >= 34 && $this->longitude <= 56;
    }
}
