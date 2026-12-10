<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Enums;

enum NutritionBasis: string
{
    case PerServing = 'per_serving';
    case Per100g = 'per_100g';
    case Per100ml = 'per_100ml';
}
