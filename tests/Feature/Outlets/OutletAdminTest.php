<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Database\Seeders\MadinahDemoSeeder;
use App\Modules\Outlets\Events\OutletPublished;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('media');
    Storage::fake('media_originals');
});

function outletStaff(TestCase $test, string $role = 'admin'): DashboardClient
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return (new DashboardClient($test))->signIn($user);
}

/** @return array<string, mixed> */
function outletBody(array $overrides = []): array
{
    return $overrides + ['category' => 'restaurant', 'name' => ['ar' => 'مطعم الاختبار', 'en' => 'Test Restaurant']];
}

/** @return array<string, mixed> */
function branchBody(array $overrides = []): array
{
    return $overrides + [
        'city_id' => madinah()->id,
        'address' => ['ar' => 'طريق قباء', 'en' => 'Quba Road'],
        'location' => ['lat' => 24.4512, 'lng' => 39.6170],
    ];
}

it('requires outlets.manage', function () {
    $editor = outletStaff($this, 'content_editor');

    $editor->get('/api/v1/admin/outlets')->assertStatus(403);
    $editor->post('/api/v1/admin/outlets', outletBody())->assertStatus(403);
    $this->getJson('/api/v1/admin/outlets')->assertUnauthorized();
});

it('creates a draft outlet with both languages and logs it', function () {
    $admin = outletStaff($this);

    $admin->post('/api/v1/admin/outlets', outletBody())
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.name', ['ar' => 'مطعم الاختبار', 'en' => 'Test Restaurant']);

    $admin->post('/api/v1/admin/outlets', outletBody(['name' => ['ar' => 'فقط عربي']]))
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['name.en']]]);

    expect(Outlet::query()->sole()->search_ar)->toContain('مطعم')
        ->and(Activity::query()->where('log_name', 'outlets')->where('event', 'outlet.created')->exists())->toBeTrue();
});

it('adds branches inside an active city only', function () {
    $admin = outletStaff($this);
    $id = $admin->post('/api/v1/admin/outlets', outletBody())->json('data.id');

    $admin->post("/api/v1/admin/outlets/{$id}/branches", branchBody())
        ->assertCreated()
        ->assertJsonPath('data.location', ['lat' => 24.4512, 'lng' => 39.617])
        ->assertJsonPath('data.status', 'active');

    $admin->post("/api/v1/admin/outlets/{$id}/branches", branchBody(['location' => ['lat' => 30.0444, 'lng' => 31.2357]]))
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['location']]]);
    $admin->post("/api/v1/admin/outlets/{$id}/branches", branchBody(['city_id' => '01JAAAAAAAAAAAAAAAAAAAAAAA']))
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['city_id']]]);
});

it('replaces weekly hours and refuses overlaps', function () {
    $admin = outletStaff($this);
    $branch = makeBranch(makeOutlet(), 24.4680, 39.6112, hours: [[0, '08:00', '12:00']]);

    $admin->put("/api/v1/admin/branches/{$branch->id}/hours", ['hours' => [
        ['day_of_week' => 3, 'opens_at' => '06:00', 'closes_at' => '12:00'],
        ['day_of_week' => 3, 'opens_at' => '16:00', 'closes_at' => '01:00'],
    ]])->assertOk()->assertJsonCount(2, 'data.hours')->assertJsonPath('data.is_open_24h', false);

    $admin->put("/api/v1/admin/branches/{$branch->id}/hours", ['hours' => [
        ['day_of_week' => 3, 'opens_at' => '06:00', 'closes_at' => '12:00'],
        ['day_of_week' => 3, 'opens_at' => '11:00', 'closes_at' => '13:00'],
    ]])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['hours']]]);

    $admin->put("/api/v1/admin/branches/{$branch->id}/hours", ['hours' => [['day_of_week' => 9, 'opens_at' => '25:00', 'closes_at' => '01:00']]])
        ->assertStatus(422);
});

it('adds, edits and deletes a Ramadan exception', function () {
    $admin = outletStaff($this);
    $branch = makeBranch(makeOutlet(), 24.4680, 39.6112);

    $admin->post("/api/v1/admin/branches/{$branch->id}/hour-exceptions", [
        'starts_on' => '2027-02-08', 'ends_on' => '2027-03-09',
        'label' => ['ar' => 'رمضان', 'en' => 'Ramadan'],
        'hours' => [['opens_at' => '20:00', 'closes_at' => '03:00']],
    ])->assertCreated()->assertJsonPath('data.hour_exceptions.0.label.en', 'Ramadan');

    $exceptionId = Branch::query()->find($branch->id)?->hourExceptions()->value('id');
    $admin->patch("/api/v1/admin/hour-exceptions/{$exceptionId}", ['is_closed' => true])
        ->assertOk()->assertJsonPath('data.hour_exceptions.0.is_closed', true)->assertJsonPath('data.hour_exceptions.0.hours', null);
    $admin->delete("/api/v1/admin/hour-exceptions/{$exceptionId}")->assertNoContent();

    $admin->post("/api/v1/admin/branches/{$branch->id}/hour-exceptions", ['starts_on' => '2027-03-09', 'ends_on' => '2027-02-08'])
        ->assertStatus(422);
});

it('publishes only a complete outlet, then raises OutletPublished', function () {
    Event::fake([OutletPublished::class]);
    $admin = outletStaff($this);
    $id = $admin->post('/api/v1/admin/outlets', outletBody())->json('data.id');

    $admin->post("/api/v1/admin/outlets/{$id}/publish")
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'OUTLET_NOT_READY')
        ->assertJsonPath('error.details.missing', ['logo', 'active_branch_with_hours']);

    $admin->post("/api/v1/admin/outlets/{$id}/branches", branchBody(['is_open_24h' => true]))->assertCreated();
    $admin->json('POST', "/api/v1/admin/outlets/{$id}/media/logo", ['file' => UploadedFile::fake()->image('logo.jpg', 800, 800)])->assertCreated();

    $admin->post("/api/v1/admin/outlets/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
    Event::assertDispatched(OutletPublished::class, fn (OutletPublished $e) => $e->outletId === $id);

    $this->getJson('/api/v1/app/branches?lat=24.4512&lng=39.6170')->assertJsonCount(1, 'data');

    $admin->post("/api/v1/admin/outlets/{$id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->getJson('/api/v1/app/branches?lat=24.4512&lng=39.6170')->assertJsonCount(0, 'data');
});

it('keeps photo originals private and serves WebP conversions', function () {
    $admin = outletStaff($this);
    $outlet = makeOutlet();

    $response = $admin->json('POST', "/api/v1/admin/outlets/{$outlet->id}/media/cover", ['file' => UploadedFile::fake()->image('cover.jpg', 2000, 1000)])
        ->assertCreated();

    $urls = $response->json('data.cover');
    expect($urls['thumb'])->toEndWith('.webp')->and($urls['large'])->toEndWith('.webp');
    expect(Storage::disk('media_originals')->allFiles())->toHaveCount(1)
        ->and(collect(Storage::disk('media')->allFiles())->every(fn (string $f) => str_ends_with($f, '.webp')))->toBeTrue();

    $admin->json('POST', "/api/v1/admin/outlets/{$outlet->id}/media/cover", ['file' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
        ->assertStatus(422);

    $mediaId = $urls['id'];
    $admin->delete("/api/v1/admin/outlets/{$outlet->id}/media/{$mediaId}")->assertNoContent();
    $admin->delete('/api/v1/admin/outlets/'.makeOutlet()->id."/media/{$mediaId}")->assertNotFound();
});

it('limits the gallery to ten photos', function () {
    $admin = outletStaff($this);
    $outlet = makeOutlet();

    foreach (range(1, 10) as $i) {
        $outlet->addMedia(UploadedFile::fake()->image("g{$i}.jpg", 100, 100))->toMediaCollection('gallery');
    }

    $admin->json('POST', "/api/v1/admin/outlets/{$outlet->id}/media/gallery", ['file' => UploadedFile::fake()->image('g11.jpg', 100, 100)])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'GALLERY_FULL');
});

it('lets nutrition reviewers grant the healthy-choice badge, not content editors', function () {
    $outlet = makeOutlet();
    outletStaff($this, 'content_editor')->put("/api/v1/admin/outlets/{$outlet->id}/badges/healthy_choice")->assertStatus(403);

    $reviewer = outletStaff($this, 'nutrition_reviewer');
    $reviewer->put("/api/v1/admin/outlets/{$outlet->id}/badges/healthy_choice", ['note' => 'Menu reviewed'])
        ->assertOk()
        ->assertJsonPath('data.badges.0.badge', 'healthy_choice')
        ->assertJsonPath('data.badges.0.note', 'Menu reviewed');

    $reviewer->delete("/api/v1/admin/outlets/{$outlet->id}/badges/healthy_choice")->assertNoContent();
    expect($outlet->badges()->count())->toBe(0);
});

it('deletes and restores outlets and branches', function () {
    $admin = outletStaff($this);
    $outlet = makeOutlet();
    $branch = makeBranch($outlet, 24.4680, 39.6112);

    $admin->delete("/api/v1/admin/branches/{$branch->id}")->assertNoContent();
    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112')->assertJsonCount(0, 'data');
    $admin->post("/api/v1/admin/branches/{$branch->id}/restore")->assertOk();

    $admin->delete("/api/v1/admin/outlets/{$outlet->id}")->assertNoContent();
    $admin->get('/api/v1/admin/outlets?trashed=only')->assertJsonCount(1, 'data');
    $admin->post("/api/v1/admin/outlets/{$outlet->id}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112')->assertJsonCount(1, 'data');
});

it('seeds fictional demo outlets outside production only', function () {
    $this->seed(MadinahDemoSeeder::class);
    expect(Outlet::query()->count())->toBe(40);

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => $this->seed(MadinahDemoSeeder::class))->toThrow(RuntimeException::class);
});
