<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class OtpTooManyAttemptsException extends IdentityException
{
    public function errorCode(): string
    {
        return 'OTP_TOO_MANY_ATTEMPTS';
    }

    public function status(): int
    {
        return 429;
    }
}
