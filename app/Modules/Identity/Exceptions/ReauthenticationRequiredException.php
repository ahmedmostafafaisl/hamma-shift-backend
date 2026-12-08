<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class ReauthenticationRequiredException extends IdentityException
{
    public function errorCode(): string
    {
        return 'REAUTHENTICATION_REQUIRED';
    }

    public function status(): int
    {
        return 403;
    }
}
