<?php

declare(strict_types=1);

use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Outlets\Models\Outlet;

/*
 * Menu and nutrition test data. Dish names are fictional.
 */

function makeSection(Outlet $outlet, string $en = 'Salads', string $ar = 'سلطات', int $position = 1): MenuSection
{
    $section = new MenuSection(['outlet_id' => $outlet->id, 'name' => ['ar' => $ar, 'en' => $en]]);
    $section->position = $position;
    $section->save();

    return $section;
}

function makeMenuItem(Outlet $outlet, array $overrides = []): MenuItem
{
    return MenuItem::query()->create($overrides + [
        'outlet_id' => $outlet->id,
        'name' => ['ar' => 'سلطة دجاج', 'en' => 'Chicken salad'],
    ]);
}

/** Valid values (4p + 4c + 9f = 418 kcal). */
function nutritionValues(array $overrides = []): array
{
    return $overrides + [
        'basis' => 'per_serving', 'serving_size' => 350, 'serving_unit' => 'g',
        'energy_kcal' => 420, 'protein_g' => 35, 'carbohydrate_g' => 20, 'sugars_g' => 6,
        'fat_g' => 22, 'saturated_fat_g' => 5, 'fibre_g' => 5, 'sodium_mg' => 780,
        'allergens' => ['milk'], 'may_contain' => ['sesame'], 'source' => 'label',
    ];
}

/** A submission written straight to the database; verified ones become the subject's current values. */
function makeSubmission(MenuItem|Product $subject, array $values = [], SubmissionStatus $status = SubmissionStatus::Verified, ?string $submittedBy = null): NutritionSubmission
{
    $submission = new NutritionSubmission(nutritionValues($values));
    $submission->subject()->associate($subject);
    $submission->forceFill([
        'status' => $status,
        'submitted_via' => 'dashboard',
        'submitted_by' => $submittedBy,
        'reviewed_at' => $status === SubmissionStatus::Verified ? now() : null,
    ])->save();

    if ($status === SubmissionStatus::Verified) {
        $subject::withTrashed()->whereKey($subject->getKey())->toBase()->update(['current_nutrition_id' => $submission->id]);
        $subject->refresh();
    }

    return $submission;
}

function makeProduct(string $gtin = '06281000000014', array $overrides = []): Product
{
    return Product::query()->create($overrides + ['gtin' => $gtin, 'name' => ['ar' => 'لبن', 'en' => 'Laban'], 'brand' => ['ar' => 'مزرعة', 'en' => 'Farm']]);
}
