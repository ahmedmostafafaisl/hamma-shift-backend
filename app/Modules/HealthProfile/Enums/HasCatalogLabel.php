<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Enum cases with Arabic and English labels in Lang/{ar,en}/catalog.php (ADR-006). */
trait HasCatalogLabel
{
    abstract public static function catalogGroup(): string;

    public function label(): string
    {
        $key = 'health_profile::catalog.'.static::catalogGroup().'.'.$this->value;
        $label = __($key);

        return is_string($label) ? $label : $this->value;
    }
}
