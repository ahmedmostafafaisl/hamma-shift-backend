<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class CannotChangeOwnAccessException extends IdentityException
{
    public function errorCode(): string
    {
        return 'CANNOT_CHANGE_OWN_ACCESS';
    }

    public function status(): int
    {
        return 403;
    }
}
