<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class TwoFactorInvalidException extends IdentityException
{
    public function errorCode(): string
    {
        return 'TWO_FACTOR_INVALID';
    }

    public function status(): int
    {
        return 422;
    }
}
