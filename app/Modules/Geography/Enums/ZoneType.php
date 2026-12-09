<?php

declare(strict_types=1);

namespace App\Modules\Geography\Enums;

/** Decision G4. */
enum ZoneType: string
{
    case HaramArea = 'haram_area';
    case District = 'district';
    case LandmarkArea = 'landmark_area';
    case ServiceArea = 'service_area';

    public function label(): string
    {
        $label = __('geography::catalog.zone_types.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
