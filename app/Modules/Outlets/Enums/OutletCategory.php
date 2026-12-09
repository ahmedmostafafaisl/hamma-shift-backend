<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Enums;

/** Decision O2: one category per outlet. */
enum OutletCategory: string
{
    case Restaurant = 'restaurant';
    case Cafe = 'cafe';
    case Bakery = 'bakery';
    case JuiceBar = 'juice_bar';
    case FoodKiosk = 'food_kiosk';
    case Supermarket = 'supermarket';

    public function label(?string $locale = null): string
    {
        $label = __('outlets::catalog.categories.'.$this->value, [], $locale);

        return is_string($label) ? $label : $this->value;
    }
}
