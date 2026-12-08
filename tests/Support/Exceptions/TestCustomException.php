<?php

declare(strict_types=1);

namespace Tests\Support\Exceptions;

use App\Shared\Exceptions\ApiException;

/** Test-only module-style exception with its own code, status and details. */
final class TestCustomException extends ApiException
{
    public function errorCode(): string
    {
        return 'TEST_CUSTOM_CODE';
    }

    public function status(): int
    {
        return 409;
    }
}
