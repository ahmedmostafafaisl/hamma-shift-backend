<?php

declare(strict_types=1);

namespace App\Modules\Diary\Exceptions;

use App\Shared\Exceptions\ApiException;

/** Decision D4: a dish or product without verified values cannot be logged as such. */
final class NutritionNotVerifiedException extends ApiException
{
    public function errorCode(): string
    {
        return 'NUTRITION_NOT_VERIFIED';
    }

    public function status(): int
    {
        return 422;
    }

    public function translationKey(): string
    {
        return 'diary::errors.NUTRITION_NOT_VERIFIED';
    }
}
