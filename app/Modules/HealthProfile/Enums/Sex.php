<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Used with age, weight and height for calorie maths (M7). */
enum Sex: string
{
    use HasCatalogLabel;

    case Male = 'male';
    case Female = 'female';

    public static function catalogGroup(): string
    {
        return 'sexes';
    }
}
