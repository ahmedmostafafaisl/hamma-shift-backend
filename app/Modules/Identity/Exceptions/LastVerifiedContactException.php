<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class LastVerifiedContactException extends IdentityException
{
    public function errorCode(): string
    {
        return 'LAST_VERIFIED_CONTACT';
    }

    public function status(): int
    {
        return 422;
    }
}
