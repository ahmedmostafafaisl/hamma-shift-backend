<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Exceptions;

use App\Shared\Exceptions\ApiException;

/** Messages live in app/Modules/HealthProfile/Lang/{ar,en}/errors.php. */
abstract class HealthProfileException extends ApiException
{
    public function translationKey(): string
    {
        return 'health_profile::errors.'.$this->errorCode();
    }
}
