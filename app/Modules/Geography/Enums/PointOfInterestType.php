<?php

declare(strict_types=1);

namespace App\Modules\Geography\Enums;

/** Decision G5. Hospitals and pharmacies are facilities (M12); restaurants are outlets (M4). */
enum PointOfInterestType: string
{
    case HolySite = 'holy_site';
    case Mosque = 'mosque';
    case HaramGate = 'haram_gate';
    case Landmark = 'landmark';
    case BusStation = 'bus_station';
    case Parking = 'parking';

    public function label(): string
    {
        $label = __('geography::catalog.poi_types.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }
}
