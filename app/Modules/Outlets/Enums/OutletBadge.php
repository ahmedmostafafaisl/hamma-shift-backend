<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Enums;

/** Decision O4: granted by hand with a note. New badges are new cases, no schema change. */
enum OutletBadge: string
{
    case HealthyChoice = 'healthy_choice';

    public function label(): string
    {
        $label = __('outlets::catalog.badges.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
