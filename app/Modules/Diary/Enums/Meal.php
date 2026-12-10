<?php

declare(strict_types=1);

namespace App\Modules\Diary\Enums;

/** Decision D2, in display order. */
enum Meal: string
{
    case Suhoor = 'suhoor';
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';
    case Snack = 'snack';
    case Iftar = 'iftar';
    case Dinner = 'dinner';

    public function label(): string
    {
        $label = __('diary::catalog.meals.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
