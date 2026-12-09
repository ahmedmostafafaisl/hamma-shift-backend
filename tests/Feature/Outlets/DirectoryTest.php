<?php

declare(strict_types=1);

use App\Modules\Outlets\Enums\OutletStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Riyadh')));   // a Wednesday

function nearMe(string $query = ''): string
{
    return '/api/v1/app/branches?lat=24.4672&lng=39.6112'.$query;
}

it('lists nearby branches nearest first, with the outlet card and opening status', function () {
    $cafe = makeOutlet(['name' => ['ar' => 'مقهى', 'en' => 'Cafe']], healthy: true);
    makeBranch($cafe, 24.4690, 39.6112);                                   // ~200 m, open 24 h
    $bakery = makeOutlet(['category' => 'bakery', 'name' => ['ar' => 'مخبز', 'en' => 'Bakery']]);
    makeBranch($bakery, 24.4680, 39.6112, hours: [[3, '06:00', '09:00']]);  // ~90 m, closed at 10:00
    makeBranch(makeOutlet(), 24.5200, 39.6112);                            // ~5.9 km, outside 2 km

    $this->getJson(nearMe(), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.*.outlet.name', ['Bakery', 'Cafe'])
        ->assertJsonPath('data.0.open_now', false)
        ->assertJsonPath('data.1.open_now', true)
        ->assertJsonPath('data.1.outlet.badges', ['healthy_choice'])
        ->assertJsonPath('data.1.outlet.category_label', 'Café')
        ->assertJsonPath('meta.next_cursor', null)
        ->assertJsonMissingPath('data.0.weekly_hours');
});

it('filters by category, healthy choice, open now and outlet', function () {
    $cafe = makeOutlet(healthy: true);
    makeBranch($cafe, 24.4690, 39.6112);
    $bakery = makeOutlet(['category' => 'bakery']);
    makeBranch($bakery, 24.4680, 39.6112, hours: [[3, '06:00', '09:00']]);

    $this->getJson(nearMe('&filter[category]=bakery'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.outlet.id', $bakery->id);
    $this->getJson(nearMe('&filter[healthy]=1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.outlet.id', $cafe->id);
    $this->getJson(nearMe('&filter[open_now]=1'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.outlet.id', $cafe->id);
    $this->getJson(nearMe("&filter[outlet]={$bakery->id}"))->assertJsonCount(1, 'data');
});

it('pages through branches with a cursor', function () {
    $outlet = makeOutlet();
    foreach (range(1, 5) as $i) {
        makeBranch($outlet, 24.4672 + $i * 0.001, 39.6112, ['name' => ['ar' => "فرع {$i}", 'en' => "B{$i}"]]);
    }

    $names = [];
    $cursor = null;
    do {
        $page = $this->getJson(nearMe('&per_page=2'.($cursor ? "&cursor={$cursor}" : '')), ['Accept-Language' => 'en'])->assertOk();
        array_push($names, ...$page->json('data.*.name'));
        $cursor = $page->json('meta.next_cursor');
    } while ($cursor !== null);

    expect($names)->toBe(['B1', 'B2', 'B3', 'B4', 'B5']);
});

it('hides drafts, suspended outlets and closed branches; shows temporarily closed ones', function () {
    makeBranch(makeOutlet(['status' => OutletStatus::Draft]), 24.4680, 39.6112);
    makeBranch(makeOutlet(['status' => OutletStatus::Suspended]), 24.4680, 39.6112);
    $outlet = makeOutlet();
    makeBranch($outlet, 24.4680, 39.6112, ['status' => 'closed']);
    makeBranch($outlet, 24.4685, 39.6112, ['status' => 'temporarily_closed']);

    $this->getJson(nearMe())
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'temporarily_closed')
        ->assertJsonPath('data.0.open_now', false);
});

it('validates the map list', function (string $query) {
    $this->getJson('/api/v1/app/branches?'.$query)->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
})->with([
    'no location' => [''],
    'radius too large' => ['lat=24.4&lng=39.6&radius=20000'],
    'unknown filter' => ['lat=24.4&lng=39.6&filter[price]=1'],
    'unknown category' => ['lat=24.4&lng=39.6&filter[category]=bar'],
    'per page too large' => ['lat=24.4&lng=39.6&per_page=51'],
    'foreign cursor' => ['lat=24.4&lng=39.6&cursor=abc'],
]);

it('shows the outlet page with branches by distance and their hours', function () {
    $outlet = makeOutlet(['description' => ['ar' => 'وصف', 'en' => 'About'], 'phone' => '+966501234567']);
    makeBranch($outlet, 24.4800, 39.6112, ['name' => ['ar' => 'بعيد', 'en' => 'Far']], [[3, '08:00', '22:00']]);
    makeBranch($outlet, 24.4680, 39.6112, ['name' => ['ar' => 'قريب', 'en' => 'Near']]);

    $this->getJson("/api/v1/app/outlets/{$outlet->id}?lat=24.4672&lng=39.6112", ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.description', 'About')
        ->assertJsonPath('data.branches.*.name', ['Near', 'Far'])
        ->assertJsonPath('data.branches.1.weekly_hours', [['day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '22:00']])
        ->assertJsonPath('data.branches.1.closes_at', '22:00')
        ->assertJsonMissingPath('data.branches.0.outlet');

    $this->getJson('/api/v1/app/outlets/'.makeOutlet(['status' => OutletStatus::Draft])->id)->assertNotFound();
});

it('shows one branch with its outlet', function () {
    $branch = makeBranch(makeOutlet(), 24.4680, 39.6112);

    $this->getJson("/api/v1/app/branches/{$branch->id}")
        ->assertOk()
        ->assertJsonPath('data.outlet.category', 'cafe')
        ->assertJsonPath('data.open_now', true);
});

it('browses a city by name in the request language, with a cursor', function () {
    foreach (['Charlie' => 'ج', 'Alpha' => 'ب', 'Bravo' => 'أ'] as $en => $ar) {
        makeBranch(makeOutlet(['name' => ['ar' => "{$ar} مقهى", 'en' => $en]]), 24.4680, 39.6112);
    }

    $first = $this->getJson('/api/v1/app/cities/madinah/outlets?per_page=2', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Alpha', 'Bravo'])
        ->assertJsonPath('data.0.branches_in_city', 1);

    $this->getJson('/api/v1/app/cities/madinah/outlets?per_page=2&cursor='.$first->json('meta.next_cursor'), ['Accept-Language' => 'en'])
        ->assertJsonPath('data.*.name', ['Charlie'])
        ->assertJsonPath('meta.next_cursor', null);

    $this->getJson('/api/v1/app/cities/makkah/outlets')->assertNotFound();
});
