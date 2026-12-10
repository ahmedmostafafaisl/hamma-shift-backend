<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** docs/api/account-deletion.md. */
final class StaffAccountException extends IdentityException
{
    public function errorCode(): string
    {
        return 'STAFF_ACCOUNT';
    }

    public function status(): int
    {
        return 403;
    }
}
