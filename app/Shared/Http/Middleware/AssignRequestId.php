<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADR-005 / ADR-009: every request gets a request ID.
 *
 * - Accepts the client's X-Request-Id if it is 8–64 safe characters, otherwise generates a ULID.
 * - Stores it in Laravel Context, so it appears in every log line of this request and
 *   travels with queued jobs dispatched by it.
 * - Echoes it in the X-Request-Id response header and in every error body.
 */
final class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    private const VALID = '/^[A-Za-z0-9._-]{8,64}$/';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->headers->get(self::HEADER);
        $requestId = is_string($incoming) && preg_match(self::VALID, $incoming) === 1
            ? $incoming
            : (string) Str::ulid();

        Context::add('request_id', $requestId);

        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }
}
