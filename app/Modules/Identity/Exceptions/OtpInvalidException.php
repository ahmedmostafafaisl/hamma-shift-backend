<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class OtpInvalidException extends IdentityException
{
    public function errorCode(): string
    {
        return 'OTP_INVALID';
    }

    public function status(): int
    {
        return 422;
    }
}
