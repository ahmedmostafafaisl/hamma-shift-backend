<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** Resend cooldown or hourly limit reached; Retry-After tells the client when to try again. */
final class OtpResendTooSoonException extends IdentityException
{
    public function __construct(int $retryAfterSeconds)
    {
        $seconds = max(1, $retryAfterSeconds);

        parent::__construct(['retry_after' => $seconds], ['Retry-After' => (string) $seconds]);
    }

    public function errorCode(): string
    {
        return 'OTP_RESEND_TOO_SOON';
    }

    public function status(): int
    {
        return 429;
    }
}
