<?php

declare(strict_types=1);

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

function geographyAdmin(TestCase $test, string $role = 'admin'): DashboardClient
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return (new DashboardClient($test))->signIn($user);
}

/** @return array<string, mixed> */
function zoneBody(array $overrides = []): array
{
    return $overrides + [
        'city_id' => madinah()->id,
        'type' => 'haram_area',
        'name' => ['ar' => 'المنطقة المركزية', 'en' => 'Central area'],
        'geometry' => squareAround(24.4672, 39.6112, 0.005),
        'is_geofence' => true,
    ];
}

it('requires geography.manage', function () {
    $editor = geographyAdmin($this, 'content_editor');

    $editor->get('/api/v1/admin/zones')->assertStatus(403);
    $editor->post('/api/v1/admin/zones', zoneBody())->assertStatus(403);
    $this->getJson('/api/v1/admin/zones')->assertUnauthorized();
});

it('creates a zone from a GeoJSON Polygon, stored as a MultiPolygon with its area, and logs it', function () {
    $admin = geographyAdmin($this);

    $admin->post('/api/v1/admin/zones', zoneBody())
        ->assertCreated()
        ->assertJsonPath('data.name', ['ar' => 'المنطقة المركزية', 'en' => 'Central area'])
        ->assertJsonPath('data.geometry.type', 'MultiPolygon')
        ->assertJsonPath('data.is_geofence', true);

    $zone = Zone::query()->sole();
    expect($zone->area_m2)->toBeGreaterThan(1_000_000)
        ->and(Activity::query()->where('log_name', 'geography')->where('event', 'zone.created')->exists())->toBeTrue();

    $this->getJson('/api/v1/app/cities/madinah/zones')->assertJsonCount(1, 'data');
});

it('refuses invalid zones', function (array $overrides, string $field) {
    geographyAdmin($this)->post('/api/v1/admin/zones', zoneBody($overrides))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'missing English name' => [['name' => ['ar' => 'منطقة']], 'name.en'],
    'not a polygon' => [['geometry' => ['type' => 'Point', 'coordinates' => [39.6, 24.4]]], 'geometry'],
    'crossing itself' => [['geometry' => ['type' => 'Polygon', 'coordinates' => [[[39.60, 24.46], [39.62, 24.48], [39.62, 24.46], [39.60, 24.48], [39.60, 24.46]]]]], 'geometry'],
    'outside Saudi Arabia' => [['geometry' => squareAround(30.0444, 31.2357, 0.01)], 'geometry'],
    'unknown type' => [['type' => 'beach'], 'type'],
    'bad colour' => [['color' => 'green'], 'color'],
]);

it('keeps zones and points inside the city boundary when the city has one', function () {
    $admin = geographyAdmin($this);
    $admin->patch('/api/v1/admin/cities/'.madinah()->id, ['boundary' => squareAround(24.4672, 39.6112, 0.05)])->assertOk();

    $admin->post('/api/v1/admin/zones', zoneBody(['geometry' => squareAround(24.60, 39.6112, 0.005)]))
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['geometry']]]);
    $admin->post('/api/v1/admin/points-of-interest', [
        'city_id' => madinah()->id, 'type' => 'landmark', 'name' => ['ar' => 'أحد', 'en' => 'Uhud'],
        'location' => ['lat' => 24.60, 'lng' => 39.6112],
    ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['location']]]);

    $admin->post('/api/v1/admin/zones', zoneBody())->assertCreated();
    $this->getJson('/api/v1/app/locate?lat=24.4672&lng=39.6112')->assertJsonPath('data.city.slug', 'madinah');
});

it('updates, deletes and restores a zone', function () {
    $admin = geographyAdmin($this);
    $id = $admin->post('/api/v1/admin/zones', zoneBody())->json('data.id');

    $admin->patch("/api/v1/admin/zones/{$id}", ['color' => '#FF0000', 'name' => ['ar' => 'الوسط', 'en' => 'Centre']])
        ->assertOk()
        ->assertJsonPath('data.color', '#FF0000')
        ->assertJsonPath('data.name.en', 'Centre');

    $admin->delete("/api/v1/admin/zones/{$id}")->assertNoContent();
    $this->getJson('/api/v1/app/cities/madinah/zones')->assertJsonCount(0, 'data');
    $admin->get('/api/v1/admin/zones?trashed=only')->assertJsonCount(1, 'data');

    $admin->post("/api/v1/admin/zones/{$id}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    $this->getJson('/api/v1/app/cities/madinah/zones')->assertJsonCount(1, 'data');
});

it('manages points of interest', function () {
    $admin = geographyAdmin($this);

    $id = $admin->post('/api/v1/admin/points-of-interest', [
        'city_id' => madinah()->id, 'type' => 'holy_site', 'name' => ['ar' => 'مسجد قباء', 'en' => 'Quba Mosque'],
        'location' => ['lat' => 24.4393, 'lng' => 39.6172],
    ])->assertCreated()->assertJsonPath('data.location', ['lat' => 24.4393, 'lng' => 39.6172])->json('data.id');

    $admin->get('/api/v1/admin/points-of-interest?search=قباء')->assertJsonCount(1, 'data');
    $admin->patch("/api/v1/admin/points-of-interest/{$id}", ['is_active' => false])->assertOk();
    $this->getJson("/api/v1/app/points-of-interest/{$id}")->assertNotFound();

    $admin->delete("/api/v1/admin/points-of-interest/{$id}")->assertNoContent();
    expect(PointOfInterest::withTrashed()->sole()->deleted_at)->not->toBeNull();
});

it('creates cities and refuses to delete a city that still has zones', function () {
    $admin = geographyAdmin($this);

    $admin->post('/api/v1/admin/cities', [
        'slug' => 'makkah', 'name' => ['ar' => 'مكة المكرمة', 'en' => 'Makkah'], 'center' => ['lat' => 21.4225, 'lng' => 39.8262],
    ])->assertCreated()->assertJsonPath('data.country_code', 'SA');

    $admin->post('/api/v1/admin/cities', ['slug' => 'makkah', 'name' => ['ar' => 'x', 'en' => 'x'], 'center' => ['lat' => 21.4, 'lng' => 39.8]])
        ->assertStatus(422);

    makeZone();
    $admin->delete('/api/v1/admin/cities/'.madinah()->id)->assertStatus(409)->assertJsonPath('error.code', 'CITY_NOT_EMPTY');
    $admin->delete('/api/v1/admin/cities/'.City::query()->where('slug', 'makkah')->value('id'))->assertNoContent();
});
