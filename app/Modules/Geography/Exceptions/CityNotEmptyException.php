<?php

declare(strict_types=1);

namespace App\Modules\Geography\Exceptions;

use App\Shared\Exceptions\ApiException;

final class CityNotEmptyException extends ApiException
{
    public function errorCode(): string
    {
        return 'CITY_NOT_EMPTY';
    }

    public function status(): int
    {
        return 409;
    }

    public function translationKey(): string
    {
        return 'geography::errors.CITY_NOT_EMPTY';
    }
}
