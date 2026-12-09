<?php

declare(strict_types=1);

use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Outlets\Enums\OutletStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the menu of a published outlet by section, with verified values only', function () {
    $outlet = makeOutlet();
    $salads = makeSection($outlet, 'Salads', 'سلطات', 1);
    $drinks = makeSection($outlet, 'Drinks', 'مشروبات', 2);
    $verified = makeMenuItem($outlet, ['section_id' => $salads->id]);
    makeSubmission($verified, ['energy_kcal' => 419.6]);
    $pending = makeMenuItem($outlet, ['section_id' => $drinks->id, 'name' => ['ar' => 'عصير', 'en' => 'Juice']]);
    makeSubmission($pending, ['energy_kcal' => 120, 'protein_g' => 1, 'carbohydrate_g' => 28, 'sugars_g' => 25, 'fat_g' => 0, 'saturated_fat_g' => 0], SubmissionStatus::Pending);
    makeMenuItem($outlet, ['name' => ['ar' => 'خبز', 'en' => 'Bread']]);

    $response = $this->getJson("/api/v1/app/outlets/{$outlet->id}/menu", ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertHeader('ETag')
        ->assertJsonPath('data.outlet_id', $outlet->id)
        ->assertJsonCount(3, 'data.sections')
        ->assertJsonPath('data.sections.0.name', 'Salads')
        ->assertJsonPath('data.sections.0.items.0.nutrition_status', 'verified')
        ->assertJsonPath('data.sections.0.items.0.energy_kcal', 420)
        ->assertJsonPath('data.sections.0.items.0.source', 'label')
        ->assertJsonPath('data.sections.0.items.0.source_label', 'From the label')
        ->assertJsonPath('data.sections.0.items.0.allergens', ['milk'])
        ->assertJsonPath('data.sections.0.items.0.may_contain', ['sesame'])
        ->assertJsonPath('data.sections.1.items.0.nutrition_status', 'pending')
        ->assertJsonPath('data.sections.1.items.0.energy_kcal', null)
        ->assertJsonPath('data.sections.2.id', null)
        ->assertJsonPath('data.sections.2.items.0.name', 'Bread');

    $this->getJson("/api/v1/app/outlets/{$outlet->id}/menu", ['Accept-Language' => 'en', 'If-None-Match' => $response->headers->get('ETag')])
        ->assertStatus(304);
});

it('filters by calories, allergens and verified values', function () {
    $outlet = makeOutlet();
    $light = makeMenuItem($outlet, ['name' => ['ar' => 'خفيف', 'en' => 'Light']]);
    makeSubmission($light, ['energy_kcal' => 150, 'protein_g' => 10, 'carbohydrate_g' => 20, 'sugars_g' => 2, 'fat_g' => 3, 'saturated_fat_g' => 1, 'allergens' => [], 'may_contain' => []]);
    $heavy = makeMenuItem($outlet, ['name' => ['ar' => 'ثقيل', 'en' => 'Heavy']]);
    makeSubmission($heavy);
    makeMenuItem($outlet, ['name' => ['ar' => 'مجهول', 'en' => 'Unknown']]);

    $names = fn (string $query): array => collect($this->getJson("/api/v1/app/outlets/{$outlet->id}/menu?{$query}", ['Accept-Language' => 'en'])
        ->assertOk()->json('data.sections'))->flatMap(fn ($s) => collect($s['items'])->pluck('name'))->all();

    expect($names(''))->toEqualCanonicalizing(['Light', 'Heavy', 'Unknown'])
        ->and($names('filter[max_kcal]=200'))->toBe(['Light'])
        ->and($names('filter[exclude_allergens]=sesame'))->toBe(['Light'])
        ->and($names('filter[exclude_allergens]=peanuts,eggs'))->toEqualCanonicalizing(['Light', 'Heavy'])
        ->and($names('filter[verified_only]=1'))->toEqualCanonicalizing(['Light', 'Heavy']);
});

it('validates menu filters', function () {
    $outlet = makeOutlet();

    $this->getJson("/api/v1/app/outlets/{$outlet->id}/menu?filter[exclude_allergens]=chocolate")
        ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');
    $this->getJson("/api/v1/app/outlets/{$outlet->id}/menu?filter[max_kcal]=-5")->assertUnprocessable();
});

it('hides menus and dishes of unpublished outlets, and archived dishes', function () {
    $draft = makeOutlet(['status' => OutletStatus::Draft, 'published_at' => null]);
    $item = makeMenuItem($draft);

    $this->getJson("/api/v1/app/outlets/{$draft->id}/menu")->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    $this->getJson("/api/v1/app/menu-items/{$item->id}")->assertNotFound();

    $published = makeOutlet();
    $archived = makeMenuItem($published);
    $archived->delete();

    $this->getJson("/api/v1/app/menu-items/{$archived->id}")->assertNotFound();
    $this->getJson("/api/v1/app/outlets/{$published->id}/menu")->assertOk()->assertJsonCount(0, 'data.sections');
    $this->getJson('/api/v1/app/outlets/01J00000000000000000000000/menu')->assertNotFound();
});

it('shows a dish with rounded verified values in the requested language', function () {
    $item = makeMenuItem(makeOutlet(), ['description' => ['ar' => 'وصف', 'en' => 'Fresh greens']]);
    makeSubmission($item, ['protein_g' => 35.04, 'sodium_mg' => 780.4, 'serving_label' => ['ar' => 'طبق', 'en' => 'Plate']]);

    $this->getJson("/api/v1/app/menu-items/{$item->id}", ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.name', 'سلطة دجاج')
        ->assertJsonPath('data.description', 'وصف')
        ->assertJsonPath('data.source_label', 'من الملصق الغذائي')
        ->assertJsonPath('data.nutrition.basis', 'per_serving')
        ->assertJsonPath('data.nutrition.serving_label', 'طبق')
        ->assertJsonPath('data.nutrition.energy_kcal', 420)
        ->assertJsonPath('data.nutrition.protein_g', 35)
        ->assertJsonPath('data.nutrition.sodium_mg', 780);
});

it('shows a dish without verified values as pending', function () {
    $item = makeMenuItem(makeOutlet());
    makeSubmission($item, [], SubmissionStatus::Pending);

    $this->getJson("/api/v1/app/menu-items/{$item->id}")
        ->assertOk()
        ->assertJsonPath('data.nutrition_status', 'pending')
        ->assertJsonPath('data.nutrition', null);
});
