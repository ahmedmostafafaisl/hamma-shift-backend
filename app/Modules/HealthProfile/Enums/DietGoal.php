<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Sensitive health data (H3). */
enum DietGoal: string
{
    use HasCatalogLabel;

    case LoseWeight = 'lose_weight';
    case Maintain = 'maintain';
    case GainWeight = 'gain_weight';

    public static function catalogGroup(): string
    {
        return 'diet_goals';
    }
}
