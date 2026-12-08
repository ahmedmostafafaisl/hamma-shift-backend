<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class InvalidCredentialsException extends IdentityException
{
    public function errorCode(): string
    {
        return 'INVALID_CREDENTIALS';
    }

    public function status(): int
    {
        return 401;
    }
}
