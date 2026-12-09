<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class StaffAlreadyExistsException extends IdentityException
{
    public function errorCode(): string
    {
        return 'STAFF_ALREADY_EXISTS';
    }

    public function status(): int
    {
        return 409;
    }
}
