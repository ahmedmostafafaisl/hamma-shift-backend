<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Sensitive health data (H3). */
enum ActivityLevel: string
{
    use HasCatalogLabel;

    case Sedentary = 'sedentary';
    case Light = 'light';
    case Moderate = 'moderate';
    case Active = 'active';

    public static function catalogGroup(): string
    {
        return 'activity_levels';
    }
}
