<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use App\Shared\Http\ErrorCode;

/** Same Idempotency-Key reused with a different request body (ADR-005). */
final class IdempotencyConflictException extends ApiException
{
    public function errorCode(): string
    {
        return ErrorCode::IdempotencyConflict->value;
    }

    public function status(): int
    {
        return ErrorCode::IdempotencyConflict->status();
    }
}
