<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;
use Throwable;

/**
 * Base for every expected, client-facing error (ADR-005).
 *
 * Modules extend this for their own codes, e.g.
 *   final class OtpExpired extends ApiException { ... code 'OTP_EXPIRED', status 422,
 *   translation 'identity::errors.OTP_EXPIRED' }
 *
 * These are business outcomes, not bugs, so they are never reported to the error tracker.
 */
abstract class ApiException extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, mixed>  $details  safe, client-facing extra data (never secrets or health data)
     * @param  array<string, string>  $headers  extra response headers (e.g. Retry-After)
     */
    public function __construct(
        private readonly array $details = [],
        private readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($this->errorCode(), 0, $previous);
    }

    /** Stable UPPER_SNAKE code clients switch on. */
    abstract public function errorCode(): string;

    abstract public function status(): int;

    /** Translation key for the human message, e.g. "errors.IDEMPOTENCY_CONFLICT" or "identity::errors.OTP_EXPIRED". */
    public function translationKey(): string
    {
        return 'errors.'.$this->errorCode();
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
