<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class ContactUnavailableException extends IdentityException
{
    public function errorCode(): string
    {
        return 'CONTACT_UNAVAILABLE';
    }

    public function status(): int
    {
        return 422;
    }
}
