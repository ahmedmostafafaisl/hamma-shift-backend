<?php

declare(strict_types=1);

namespace App\Modules\Sos\Exceptions;

use App\Shared\Exceptions\ApiException;

final class SosAlreadyAcknowledgedException extends ApiException
{
    public function errorCode(): string
    {
        return 'SOS_ALREADY_ACKNOWLEDGED';
    }

    public function status(): int
    {
        return 409;
    }

    public function translationKey(): string
    {
        return 'sos::errors.SOS_ALREADY_ACKNOWLEDGED';
    }
}
