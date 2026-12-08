<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class OtpExpiredException extends IdentityException
{
    public function errorCode(): string
    {
        return 'OTP_EXPIRED';
    }

    public function status(): int
    {
        return 422;
    }
}
