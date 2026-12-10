<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** docs/api/account-deletion.md. */
final class ExportTooSoonException extends IdentityException
{
    public function errorCode(): string
    {
        return 'EXPORT_TOO_SOON';
    }

    public function status(): int
    {
        return 429;
    }
}
