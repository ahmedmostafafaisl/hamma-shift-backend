<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class LastSuperAdminException extends IdentityException
{
    public function errorCode(): string
    {
        return 'LAST_SUPER_ADMIN';
    }

    public function status(): int
    {
        return 422;
    }
}
