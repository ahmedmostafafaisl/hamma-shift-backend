<?php

declare(strict_types=1);

namespace App\Shared\Idempotency;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Internal signal used by EnsureIdempotency: the endpoint answered with a non-2xx response,
 * so its transaction (key row + writes) is rolled back and the response is returned unchanged.
 * Never leaves the middleware.
 */
final class UnsuccessfulIdempotentResponse extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('Unsuccessful idempotent response');
    }
}
