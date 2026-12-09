<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Exceptions;

use App\Shared\Exceptions\ApiException;

abstract class OutletException extends ApiException
{
    public function translationKey(): string
    {
        return 'outlets::errors.'.$this->errorCode();
    }
}
