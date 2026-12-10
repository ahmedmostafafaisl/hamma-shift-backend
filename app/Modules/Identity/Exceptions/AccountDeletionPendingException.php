<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** docs/api/account-deletion.md. */
final class AccountDeletionPendingException extends IdentityException
{
    public function errorCode(): string
    {
        return 'ACCOUNT_DELETION_PENDING';
    }

    public function status(): int
    {
        return 409;
    }
}
