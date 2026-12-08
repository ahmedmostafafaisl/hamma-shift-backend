<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class EmailNotVerifiedException extends IdentityException
{
    public function errorCode(): string
    {
        return 'EMAIL_NOT_VERIFIED';
    }

    public function status(): int
    {
        return 403;
    }
}
