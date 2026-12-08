<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class AccountDisabledException extends IdentityException
{
    public function errorCode(): string
    {
        return 'ACCOUNT_DISABLED';
    }

    public function status(): int
    {
        return 403;
    }
}
