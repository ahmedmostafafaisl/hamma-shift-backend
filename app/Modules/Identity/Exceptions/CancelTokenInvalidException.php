<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** docs/api/account-deletion.md. */
final class CancelTokenInvalidException extends IdentityException
{
    public function errorCode(): string
    {
        return 'CANCEL_TOKEN_INVALID';
    }

    public function status(): int
    {
        return 401;
    }
}
