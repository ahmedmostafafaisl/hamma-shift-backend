<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class RoleRequiresSuperAdminException extends IdentityException
{
    public function errorCode(): string
    {
        return 'ROLE_REQUIRES_SUPER_ADMIN';
    }

    public function status(): int
    {
        return 403;
    }
}
