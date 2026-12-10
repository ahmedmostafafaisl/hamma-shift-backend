<?php

declare(strict_types=1);

use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Shared\Contracts\ProductNutritionLookup;
use App\Shared\Nutrition\ProductNutritionData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds a local product by EAN-13 or GTIN-14 and shows verified values', function () {
    $product = makeProduct();
    makeSubmission($product, ['basis' => 'per_100ml', 'serving_size' => null, 'serving_unit' => null, 'energy_kcal' => 60, 'protein_g' => 3, 'carbohydrate_g' => 5, 'sugars_g' => 5, 'fat_g' => 3, 'saturated_fat_g' => 2]);

    foreach (['6281000000014', '06281000000014'] as $code) {
        $this->getJson("/api/v1/app/products/barcode/{$code}", ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', 'Laban')
            ->assertJsonPath('data.nutrition_status', 'verified')
            ->assertJsonPath('data.nutrition.basis', 'per_100ml')
            ->assertJsonPath('data.energy_kcal', 60);
    }
});

it('rejects an invalid barcode', function () {
    $this->getJson('/api/v1/app/products/barcode/6281000000015')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['gtin']]]);
});

it('answers PRODUCT_NOT_FOUND when nobody knows the barcode', function () {
    $this->getJson('/api/v1/app/products/barcode/4006381333931')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'PRODUCT_NOT_FOUND');
});

it('hides archived and inactive products', function () {
    makeProduct()->delete();
    makeProduct('04006381333931', ['is_active' => false]);

    $this->getJson('/api/v1/app/products/barcode/6281000000014')->assertNotFound();
    $this->getJson('/api/v1/app/products/barcode/4006381333931')->assertNotFound();
});

it('stores vendor values as a pending partner submission, not shown until verified', function () {
    app()->instance(ProductNutritionLookup::class, new class implements ProductNutritionLookup
    {
        public function find(string $gtin): ?ProductNutritionData
        {
            return new ProductNutritionData($gtin, ['ar' => 'عصير', 'en' => 'Juice'], null, 'per_100ml', ['energy_kcal' => 45.0, 'sugars_g' => 10.0], ['milk']);
        }
    });

    $this->getJson('/api/v1/app/products/barcode/4006381333931', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.gtin', '04006381333931')
        ->assertJsonPath('data.name', 'Juice')
        ->assertJsonPath('data.nutrition_status', 'pending')
        ->assertJsonPath('data.nutrition', null);

    $submission = NutritionSubmission::query()->sole();
    expect($submission->status)->toBe(SubmissionStatus::Pending)
        ->and($submission->source->value)->toBe('partner')
        ->and($submission->submitted_via)->toBe('lookup')
        ->and(Product::query()->count())->toBe(1);

    // the second scan finds the stored product without asking the vendor again
    $this->getJson('/api/v1/app/products/barcode/4006381333931')->assertOk();
    expect(NutritionSubmission::query()->count())->toBe(1);
});
