<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class TwoFactorRequiredException extends IdentityException
{
    public function errorCode(): string
    {
        return 'TWO_FACTOR_REQUIRED';
    }

    public function status(): int
    {
        return 403;
    }
}
