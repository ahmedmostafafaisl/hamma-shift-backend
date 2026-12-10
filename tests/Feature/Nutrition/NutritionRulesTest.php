<?php

declare(strict_types=1);

use App\Modules\Nutrition\Services\NutritionRules;

beforeEach(fn () => $this->rules = new NutritionRules);

it('accepts energy close to 4p + 4c + 9f', function () {
    expect($this->rules->problems(nutritionValues()))->toBe([]);
});

it('allows ±30 kcal for small portions and ±20% for large ones', function () {
    // 4*1 + 4*5 + 9*1 = 33 → 60 is within 30 kcal
    expect($this->rules->problems(nutritionValues(['energy_kcal' => 60, 'protein_g' => 1, 'carbohydrate_g' => 5, 'sugars_g' => 1, 'fat_g' => 1, 'saturated_fat_g' => 0])))->toBe([])
        // 418 expected; 520 is more than 20% away
        ->and($this->rules->problems(nutritionValues(['energy_kcal' => 520])))->toHaveKey('energy_kcal');
});

it('flags sugars above carbohydrates and saturated fat above fat', function () {
    $problems = $this->rules->problems(nutritionValues(['sugars_g' => 25, 'saturated_fat_g' => 23]));

    expect($problems)->toHaveKeys(['sugars_g', 'saturated_fat_g']);
});

it('skips the energy check when a macro is unknown', function () {
    expect($this->rules->problems(nutritionValues(['energy_kcal' => 900, 'fat_g' => null, 'saturated_fat_g' => null])))->toBe([]);
});
