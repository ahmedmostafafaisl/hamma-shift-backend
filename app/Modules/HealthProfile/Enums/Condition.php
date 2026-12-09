<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Starter list (H4): to be confirmed by the project's medical advisor before launch. */
enum Condition: string
{
    use HasCatalogLabel;

    case DiabetesType1 = 'diabetes_type_1';
    case DiabetesType2 = 'diabetes_type_2';
    case Hypertension = 'hypertension';
    case HeartDisease = 'heart_disease';
    case KidneyDisease = 'kidney_disease';
    case Asthma = 'asthma';
    case Copd = 'copd';
    case Epilepsy = 'epilepsy';
    case Pregnancy = 'pregnancy';
    case CeliacDisease = 'celiac_disease';

    public static function catalogGroup(): string
    {
        return 'conditions';
    }
}
