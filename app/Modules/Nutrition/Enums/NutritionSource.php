<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Enums;

/** ADR-002 provenance; shown to users with its label (decision N2). */
enum NutritionSource: string
{
    case Label = 'label';
    case Lab = 'lab';
    case Partner = 'partner';
    case ReferenceEstimate = 'reference_estimate';

    public function label(): string
    {
        $label = __('nutrition::catalog.sources.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
