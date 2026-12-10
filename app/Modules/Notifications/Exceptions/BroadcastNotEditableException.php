<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Exceptions;

use App\Shared\Exceptions\ApiException;

final class BroadcastNotEditableException extends ApiException
{
    public function errorCode(): string
    {
        return 'BROADCAST_NOT_EDITABLE';
    }

    public function status(): int
    {
        return 409;
    }

    public function translationKey(): string
    {
        return 'notifications::errors.BROADCAST_NOT_EDITABLE';
    }
}
