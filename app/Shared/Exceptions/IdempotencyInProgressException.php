<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use App\Shared\Http\ErrorCode;

/**
 * Another request with the same Idempotency-Key is still running and holds its lock
 * longer than the database lock wait allows (ADR-005). The client retries after a moment.
 */
final class IdempotencyInProgressException extends ApiException
{
    public function __construct()
    {
        parent::__construct(headers: ['Retry-After' => '1']);
    }

    public function errorCode(): string
    {
        return ErrorCode::IdempotencyInProgress->value;
    }

    public function status(): int
    {
        return ErrorCode::IdempotencyInProgress->status();
    }
}
