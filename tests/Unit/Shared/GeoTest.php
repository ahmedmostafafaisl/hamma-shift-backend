<?php

declare(strict_types=1);

use App\Shared\Geo\BoundingBox;
use App\Shared\Geo\GeoPoint;

it('keeps latitude and longitude in their places', function () {
    $point = new GeoPoint(24.4672, 39.6112);

    expect($point->toPoint()->latitude)->toBe(24.4672)
        ->and($point->toPoint()->longitude)->toBe(39.6112)
        ->and($point->toArray())->toBe(['lat' => 24.4672, 'lng' => 39.6112])
        ->and(GeoPoint::fromPoint($point->toPoint())->latitude)->toBe(24.4672);
});

it('rejects impossible coordinates', function () {
    expect(fn () => new GeoPoint(95, 39))->toThrow(InvalidArgumentException::class);
});

it('knows whether a point is in Saudi Arabia', function () {
    expect((new GeoPoint(24.4672, 39.6112))->isInSaudiArabia())->toBeTrue()
        ->and((new GeoPoint(30.0444, 31.2357))->isInSaudiArabia())->toBeFalse();   // Cairo
});

it('builds a bounding box that covers the radius, longitude first in WKT', function () {
    $box = BoundingBox::around(new GeoPoint(24.4672, 39.6112), 1000);

    expect($box->maxLatitude - $box->minLatitude)->toEqualWithDelta(0.018, 0.001)
        ->and($box->maxLongitude - $box->minLongitude)->toBeGreaterThan(0.018)   // wider away from the equator
        ->and($box->toWkt())->toStartWith('POLYGON((39.');
});
