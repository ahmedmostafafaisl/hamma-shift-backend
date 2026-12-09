<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Exceptions;

use App\Shared\Exceptions\ApiException;

final class ProductNotFoundException extends ApiException
{
    public function errorCode(): string
    {
        return 'PRODUCT_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }

    public function translationKey(): string
    {
        return 'nutrition::errors.PRODUCT_NOT_FOUND';
    }
}
