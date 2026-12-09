<?php

declare(strict_types=1);

use App\Modules\Geography\Models\Zone;
use App\Modules\Geography\Services\GeographyCache;
use App\Shared\Contracts\CityLocator;
use App\Shared\Geo\GeoPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists active cities with the seeded Madinah, latitude and longitude the right way round', function () {
    $this->getJson('/api/v1/app/cities', ['Accept-Language' => ''])
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'madinah')
        ->assertJsonPath('data.0.name', 'المدينة المنورة')
        ->assertJsonPath('data.0.center', ['lat' => 24.4672, 'lng' => 39.6112])
        ->assertJsonPath('data.0.boundary', null);

    $this->getJson('/api/v1/app/cities', ['Accept-Language' => 'en'])->assertJsonPath('data.0.name', 'Madinah');
});

it('lets shared caches keep city and zone layers, with an ETag', function () {
    $response = $this->getJson('/api/v1/app/cities')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300');
    $etag = $response->headers->get('ETag');
    expect($etag)->not->toBeNull();

    $this->getJson('/api/v1/app/cities', ['If-None-Match' => (string) $etag])->assertStatus(304);
});

it('returns zone layers as GeoJSON, longitude first, by slug or ID', function () {
    makeZone();
    makeZone(['is_active' => false], 0.02);

    $response = $this->getJson('/api/v1/app/cities/madinah/zones')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.geometry.type', 'MultiPolygon')
        ->assertJsonPath('data.0.type', 'district');

    expect($response->json('data.0.geometry.coordinates.0.0.0'))->toEqualWithDelta([39.6012, 24.4572], 1e-6);

    $this->getJson('/api/v1/app/cities/'.madinah()->id.'/zones')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/app/cities/makkah/zones')->assertNotFound();
});

it('refreshes cached layers after a dashboard change', function () {
    $this->getJson('/api/v1/app/cities/madinah/zones')->assertJsonCount(0, 'data');

    makeZone();
    app(GeographyCache::class)->flush();

    $this->getJson('/api/v1/app/cities/madinah/zones')->assertJsonCount(1, 'data');
});

it('finds points of interest near a position, nearest first, within the radius', function () {
    makePoi(24.4680, 39.6112, ['name' => ['ar' => 'قريب', 'en' => 'Near']]);           // ~90 m
    makePoi(24.4750, 39.6112, ['name' => ['ar' => 'أبعد', 'en' => 'Farther']]);         // ~870 m
    makePoi(24.5000, 39.6112, ['name' => ['ar' => 'بعيد', 'en' => 'Far']]);             // ~3.6 km
    makePoi(24.4673, 39.6112, ['type' => 'parking', 'name' => ['ar' => 'موقف', 'en' => 'Parking']]);

    $response = $this->getJson('/api/v1/app/cities/madinah/points-of-interest?type=mosque&near=24.4672,39.6112&radius=1000', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Near', 'Farther']);

    expect($response->json('data.0.distance_m'))->toBeGreaterThan(80)->toBeLessThan(100)
        ->and($response->json('data.0.location'))->toBe(['lat' => 24.468, 'lng' => 39.6112]);

    $this->getJson('/api/v1/app/cities/madinah/points-of-interest')->assertJsonCount(4, 'data');
});

it('validates the radius search', function (string $query) {
    $this->getJson('/api/v1/app/cities/madinah/points-of-interest?'.$query)->assertStatus(422);
})->with(['near=abc', 'near=24.4,39.6&radius=20000', 'type=hospital']);

it('shows one active point of interest', function () {
    $poi = makePoi(24.4680, 39.6112);
    $hidden = makePoi(24.4680, 39.6113, ['is_active' => false]);

    $this->getJson("/api/v1/app/points-of-interest/{$poi->id}")->assertOk()->assertJsonPath('data.type', 'mosque');
    $this->getJson("/api/v1/app/points-of-interest/{$hidden->id}")->assertNotFound();
});

it('locates the zones containing a point, smallest first', function () {
    $big = makeZone(['name' => ['ar' => 'كبيرة', 'en' => 'Big']], 0.02);
    $small = makeZone(['name' => ['ar' => 'صغيرة', 'en' => 'Small'], 'type' => 'haram_area', 'is_geofence' => true], 0.002);

    $this->getJson('/api/v1/app/locate?lat=24.4672&lng=39.6112', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.city.slug', 'madinah')
        ->assertJsonPath('data.zones.*.id', [$small->id, $big->id])
        ->assertJsonPath('data.zones.0.is_geofence', true)
        ->assertJsonMissingPath('data.zones.0.geometry');

    $this->getJson('/api/v1/app/locate?lat=24.4672&lng=39.6250')   // inside big only
        ->assertJsonPath('data.zones.*.id', [$big->id]);

    $this->getJson('/api/v1/app/locate?lat=21.4225&lng=39.8262')   // Makkah: nothing
        ->assertJsonPath('data.city', null)
        ->assertJsonPath('data.zones', []);

    $this->getJson('/api/v1/app/locate?lat=200&lng=39')->assertStatus(422);
});

it('reports locations through the shared CityLocator contract', function () {
    $zone = makeZone();

    expect(app(CityLocator::class)->locate(new GeoPoint(24.4672, 39.6112)))
        ->toBe(['city_id' => madinah()->id, 'zone_ids' => [$zone->id]]);
    expect(Zone::query()->sole()->area_m2)->toBeGreaterThan(4_000_000);   // ~2.2 km × 2 km
});
