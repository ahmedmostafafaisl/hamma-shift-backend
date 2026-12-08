<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

final class TermsNotAcceptedException extends IdentityException
{
    public function errorCode(): string
    {
        return 'TERMS_NOT_ACCEPTED';
    }

    public function status(): int
    {
        return 422;
    }
}
