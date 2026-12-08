<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

use App\Shared\Exceptions\ApiException;

/** Identity errors: messages live in app/Modules/Identity/Lang/{ar,en}/errors.php. */
abstract class IdentityException extends ApiException
{
    public function translationKey(): string
    {
        return 'identity::errors.'.$this->errorCode();
    }
}
