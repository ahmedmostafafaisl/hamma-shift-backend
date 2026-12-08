<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class EmailRequiredForPasswordException extends IdentityException
{
    public function errorCode(): string
    {
        return 'EMAIL_REQUIRED_FOR_PASSWORD';
    }

    public function status(): int
    {
        return 422;
    }
}
