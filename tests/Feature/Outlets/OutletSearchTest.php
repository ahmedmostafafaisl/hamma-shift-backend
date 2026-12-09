<?php

declare(strict_types=1);

use App\Modules\Outlets\Enums\OutletStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\TruncatesCommittedData;

/*
 * ADR-002 V2 search through Scout's database engine. InnoDB FULLTEXT only sees committed rows,
 * so these tests commit (truncation instead of a wrapping transaction) and clean up after.
 */
uses(TruncatesCommittedData::class);

afterEach(fn () => DB::table('outlets')->delete());

it('finds outlets by Arabic name however it is spelled', function (string $query) {
    $match = makeOutlet(['category' => 'restaurant', 'name' => ['ar' => 'مطعم السَّلطة الخضراء', 'en' => 'Green Salad House']]);
    makeBranch($match, 24.4680, 39.6112);
    makeBranch(makeOutlet(['name' => ['ar' => 'مخبز الحي', 'en' => 'Corner Bakery']]), 24.4685, 39.6112);

    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112&q='.urlencode($query))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.outlet.id', $match->id);
})->with(['سلطة', 'سلطه', 'السلطة', 'والسلطة', 'salad', 'SALAD']);

it('also matches the category label and branch names', function () {
    $outlet = makeOutlet(['category' => 'juice_bar', 'name' => ['ar' => 'الواحة', 'en' => 'Oasis']]);
    makeBranch($outlet, 24.4680, 39.6112, ['name' => ['ar' => 'فرع قباء', 'en' => 'Quba branch']]);

    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112&q='.urlencode('عصائر'))->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112&q='.urlencode('قباء'))->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112&q=pizza')->assertJsonCount(0, 'data');
});

it('never returns unpublished outlets from search', function () {
    makeBranch(makeOutlet(['status' => OutletStatus::Draft, 'name' => ['ar' => 'سلطة سرية', 'en' => 'Secret Salad']]), 24.4680, 39.6112);

    $this->getJson('/api/v1/app/branches?lat=24.4672&lng=39.6112&q=salad')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/app/cities/madinah/outlets?q=salad')->assertJsonCount(0, 'data');
});

it('searches a city without a location', function () {
    makeBranch(makeOutlet(['name' => ['ar' => 'قهوة المدينة', 'en' => 'Madinah Coffee']]), 24.4680, 39.6112);
    makeBranch(makeOutlet(['name' => ['ar' => 'مخبز', 'en' => 'Bakery']]), 24.4680, 39.6112);

    $this->getJson('/api/v1/app/cities/madinah/outlets?q='.urlencode('قهوه'), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Madinah Coffee'])
        ->assertJsonPath('meta.next_cursor', null);
});
