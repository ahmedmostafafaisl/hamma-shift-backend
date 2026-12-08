<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class TwoFactorAlreadyEnabledException extends IdentityException
{
    public function errorCode(): string
    {
        return 'TWO_FACTOR_ALREADY_ENABLED';
    }

    public function status(): int
    {
        return 409;
    }
}
