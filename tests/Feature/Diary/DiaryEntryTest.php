<?php

declare(strict_types=1);

use App\Modules\Diary\Events\DiaryEntryLogged;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Outlets\Enums\OutletStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC')));

it('logs a verified menu item with the values of the amount eaten', function () {
    Event::fake([DiaryEntryLogged::class]);
    [$user, $token] = diaryUser();
    $item = makeMenuItem(makeOutlet());
    makeSubmission($item);

    $response = $this->postJson('/api/v1/app/me/diary/entries', [
        'kind' => 'menu_item', 'menu_item_id' => $item->id, 'servings' => 1.5, 'meal' => 'lunch',
    ], diaryHeaders($token, 'key-lunch-0001', ['Accept-Language' => 'en']))
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.kind', 'menu_item')
        ->assertJsonPath('data.menu_item_id', $item->id)
        ->assertJsonPath('data.name', 'Chicken salad')
        ->assertJsonPath('data.servings', 1.5)
        ->assertJsonPath('data.energy_kcal', 630)
        ->assertJsonPath('data.protein_g', 52.5)
        ->assertJsonPath('data.sodium_mg', 1170)
        ->assertJsonPath('data.allergens', ['milk'])
        ->assertJsonPath('data.source_label', 'From the label')
        ->assertJsonPath('data.date', '2026-12-10');

    // the same key replays the same entry
    $this->postJson('/api/v1/app/me/diary/entries', [
        'kind' => 'menu_item', 'menu_item_id' => $item->id, 'servings' => 1.5, 'meal' => 'lunch',
    ], diaryHeaders($token, 'key-lunch-0001'))->assertCreated()->assertJsonPath('data.id', $response->json('data.id'));

    expect(DiaryEntry::query()->count())->toBe(1)
        ->and(DiaryEntry::query()->sole()->user_id)->toBe($user->id);
    Event::assertDispatchedTimes(DiaryEntryLogged::class, 1);
});

it('requires an Idempotency-Key and a signed-in user', function () {
    [, $token] = diaryUser();

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'energy_kcal' => 70, 'meal' => 'iftar'], asBearer($token))
        ->assertUnprocessable();

    app('auth')->forgetGuards();   // the test app is reused between requests
    $this->postJson('/api/v1/app/me/diary/entries', [], ['Idempotency-Key' => 'abcdefgh1234'])->assertUnauthorized();
    $this->getJson('/api/v1/app/me/diary/entries')->assertUnauthorized();
});

it('logs per-100 products by amount', function () {
    [, $token] = diaryUser();
    $product = makeProduct();
    makeSubmission($product, ['basis' => 'per_100ml', 'serving_size' => null, 'serving_unit' => null, 'energy_kcal' => 60, 'protein_g' => 3, 'carbohydrate_g' => 5, 'sugars_g' => 5, 'fat_g' => 3, 'saturated_fat_g' => 2, 'sodium_mg' => 40]);

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'product', 'product_id' => $product->id, 'amount' => 250, 'meal' => 'snack'], diaryHeaders($token))
        ->assertCreated()
        ->assertJsonPath('data.amount', 250)
        ->assertJsonPath('data.amount_unit', 'ml')
        ->assertJsonPath('data.servings', null)
        ->assertJsonPath('data.energy_kcal', 150)
        ->assertJsonPath('data.sodium_mg', 100);

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'product', 'product_id' => $product->id, 'servings' => 1, 'meal' => 'snack'], diaryHeaders($token))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['amount']]]);
});

it('refuses items without verified values, unpublished outlets and inactive products', function () {
    [, $token] = diaryUser();
    $pending = makeMenuItem(makeOutlet());
    makeSubmission($pending, [], SubmissionStatus::Pending);
    $hidden = makeMenuItem(makeOutlet(['status' => OutletStatus::Draft, 'published_at' => null]));
    makeSubmission($hidden);
    $inactive = makeProduct('04006381333931', ['is_active' => false]);
    makeSubmission($inactive);

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'menu_item', 'menu_item_id' => $pending->id, 'servings' => 1, 'meal' => 'lunch'], diaryHeaders($token))
        ->assertUnprocessable()->assertJsonPath('error.code', 'NUTRITION_NOT_VERIFIED');
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'menu_item', 'menu_item_id' => $hidden->id, 'servings' => 1, 'meal' => 'lunch'], diaryHeaders($token))
        ->assertNotFound();
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'product', 'product_id' => $inactive->id, 'amount' => 100, 'meal' => 'lunch'], diaryHeaders($token))
        ->assertNotFound();
    expect(DiaryEntry::query()->count())->toBe(0);
});

it('logs manual entries in the language typed', function () {
    [, $token] = diaryUser();

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'تمر', 'energy_kcal' => 23, 'carbohydrate_g' => 6, 'servings' => 3, 'meal' => 'iftar'], diaryHeaders($token, null, ['Accept-Language' => 'ar']))
        ->assertCreated()
        ->assertJsonPath('data.name', 'تمر')
        ->assertJsonPath('data.energy_kcal', 69)
        ->assertJsonPath('data.carbohydrate_g', 18)
        ->assertJsonPath('data.protein_g', null)
        ->assertJsonPath('data.source', 'user')
        ->assertJsonPath('data.source_label', 'أدخلتها بنفسك');

    // shown in English too (falls back to the only language it has)
    $this->getJson('/api/v1/app/me/diary/entries', asBearer($token, ['Accept-Language' => 'en']))->assertJsonPath('data.0.name', 'تمر');

    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'meal' => 'iftar'], diaryHeaders($token))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['energy_kcal']]]);
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'energy_kcal' => 70, 'servings' => 0.3, 'meal' => 'iftar'], diaryHeaders($token))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['servings']]]);
    $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Dates', 'energy_kcal' => 70, 'meal' => 'brunch'], diaryHeaders($token))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['meal']]]);
});

it('keeps the snapshot when the dish is corrected later, also when the quantity changes', function () {
    [, $token] = diaryUser();
    $item = makeMenuItem(makeOutlet());
    makeSubmission($item);
    $id = $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'menu_item', 'menu_item_id' => $item->id, 'servings' => 1, 'meal' => 'lunch'], diaryHeaders($token))->json('data.id');

    makeSubmission($item, ['energy_kcal' => 300, 'protein_g' => 30, 'carbohydrate_g' => 20, 'sugars_g' => 5, 'fat_g' => 10, 'saturated_fat_g' => 3]);

    $this->patchJson("/api/v1/app/me/diary/entries/{$id}", ['servings' => 2, 'meal' => 'dinner'], asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.energy_kcal', 840)
        ->assertJsonPath('data.meal', 'dinner');
});

it('edits manual entries and rescales them', function () {
    [, $token] = diaryUser();
    $id = $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Laban', 'energy_kcal' => 100, 'fat_g' => 4, 'meal' => 'snack'], diaryHeaders($token))->json('data.id');

    $this->patchJson("/api/v1/app/me/diary/entries/{$id}", ['servings' => 2], asBearer($token))
        ->assertOk()->assertJsonPath('data.energy_kcal', 200)->assertJsonPath('data.fat_g', 8);
    $this->patchJson("/api/v1/app/me/diary/entries/{$id}", ['energy_kcal' => 120, 'name' => 'Laban (large)'], asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()->assertJsonPath('data.energy_kcal', 240)->assertJsonPath('data.fat_g', 8)->assertJsonPath('data.name', 'Laban (large)');
});

it('limits consumed_at to the last 30 days and uses the Riyadh day', function () {
    [, $token] = diaryUser();
    $manual = ['kind' => 'manual', 'name' => 'Soup', 'energy_kcal' => 150, 'meal' => 'suhoor'];

    $this->postJson('/api/v1/app/me/diary/entries', $manual + ['consumed_at' => '2026-12-11T12:00:00Z'], diaryHeaders($token))->assertUnprocessable();
    $this->postJson('/api/v1/app/me/diary/entries', $manual + ['consumed_at' => '2026-11-09T12:00:00Z'], diaryHeaders($token))->assertUnprocessable();

    // 21:30 UTC on 9 Dec is 00:30 on 10 Dec in Riyadh
    $this->postJson('/api/v1/app/me/diary/entries', $manual + ['consumed_at' => '2026-12-09T21:30:00Z'], diaryHeaders($token))
        ->assertCreated()->assertJsonPath('data.date', '2026-12-10');
    $this->postJson('/api/v1/app/me/diary/entries', $manual + ['consumed_at' => '2026-12-09T20:59:00Z'], diaryHeaders($token))
        ->assertCreated()->assertJsonPath('data.date', '2026-12-09');
});

it('keeps entries to their owner, super admins included', function () {
    [, $owner] = diaryUser();
    $id = $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => 'Tea', 'energy_kcal' => 30, 'meal' => 'snack'], diaryHeaders($owner))->json('data.id');

    foreach (['user', 'super_admin'] as $role) {
        [, $other] = diaryUser($role);
        $this->patchJson("/api/v1/app/me/diary/entries/{$id}", ['servings' => 2], asBearer($other))->assertNotFound();
        $this->deleteJson("/api/v1/app/me/diary/entries/{$id}", [], asBearer($other))->assertNotFound();
        $this->getJson('/api/v1/app/me/diary/entries', asBearer($other))->assertOk()->assertJsonCount(0, 'data');
    }

    $this->deleteJson("/api/v1/app/me/diary/entries/{$id}", [], asBearer($owner))->assertNoContent();
    expect(DiaryEntry::query()->count())->toBe(0);
    $this->deleteJson("/api/v1/app/me/diary/entries/{$id}", [], asBearer($owner))->assertNotFound();
});

it('pages the history newest first with a cursor and date filters', function () {
    [, $token] = diaryUser();

    foreach (['2026-12-08T08:00:00Z', '2026-12-09T08:00:00Z', '2026-12-10T08:00:00Z'] as $i => $at) {
        $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => "Meal {$i}", 'energy_kcal' => 100, 'meal' => 'lunch', 'consumed_at' => $at], diaryHeaders($token, null, ['Accept-Language' => 'en']));
    }

    $first = $this->getJson('/api/v1/app/me/diary/entries?per_page=2', asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Meal 2')->assertJsonPath('meta.per_page', 2);
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->toBeString();

    $this->getJson("/api/v1/app/me/diary/entries?per_page=2&cursor={$cursor}", asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Meal 0')->assertJsonPath('meta.next_cursor', null);

    $this->getJson('/api/v1/app/me/diary/entries?filter[from]=2026-12-09&filter[to]=2026-12-09', asBearer($token))->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/app/me/diary/entries?cursor=not-ours', asBearer($token))->assertUnprocessable();
});
