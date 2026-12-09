<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Exceptions\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception on /api/* as the ADR-005 error envelope:
 *
 *   {"error": {"code": "NOT_FOUND", "message": "…", "details": {}, "request_id": "…"}}
 *
 * Never exposes stack traces, SQL or class names, except `details.debug` when
 * APP_DEBUG is on AND the environment is local.
 */
final class ApiExceptionRenderer
{
    public function __construct(private readonly Application $app) {}

    public function render(Throwable $e): JsonResponse
    {
        [$code, $status, $translationKey, $details, $headers] = $this->describe($e);

        if ($status >= 500 && $this->app->hasDebugModeEnabled() && $this->app->environment('local')) {
            $details['debug'] = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ];
        }

        return new JsonResponse(
            [
                'error' => [
                    'code' => $code,
                    'message' => $this->message($translationKey, $code),
                    'details' => $details === [] ? new \stdClass : $details,
                    'request_id' => Context::get('request_id'),
                ],
            ],
            $status,
            $headers,
        );
    }

    /**
     * @return array{0: string, 1: int, 2: string, 3: array<string, mixed>, 4: array<string, string>}
     */
    private function describe(Throwable $e): array
    {
        if ($e instanceof ApiException) {
            return [$e->errorCode(), $e->status(), $e->translationKey(), $e->details(), $e->headers()];
        }

        if ($e instanceof ValidationException) {
            return $this->shared(ErrorCode::ValidationFailed, $e->errors());
        }

        if ($e instanceof AuthenticationException) {
            return $this->shared(ErrorCode::Unauthenticated);
        }

        if ($e instanceof AuthorizationException) {
            // Policies hide records the user may not know about with Response::denyAsNotFound() (ADR-004).
            return $this->shared($e->hasStatus() && $e->status() === 404 ? ErrorCode::NotFound : ErrorCode::Forbidden);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof RecordsNotFoundException) {
            return $this->shared(ErrorCode::NotFound);
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $code = ErrorCode::fromStatus($status);

            /** @var array<string, string> $headers */
            $headers = $e->getHeaders();

            return [$code->value, $status, 'errors.'.$code->value, [], $headers];
        }

        return $this->shared(ErrorCode::ServerError);
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array{0: string, 1: int, 2: string, 3: array<string, mixed>, 4: array<string, string>}
     */
    private function shared(ErrorCode $code, array $details = []): array
    {
        return [$code->value, $code->status(), 'errors.'.$code->value, $details, []];
    }

    private function message(string $translationKey, string $code): string
    {
        // Unknown key: fall back to the generic message for the status family rather than leaking the key.
        $key = Lang::has($translationKey)
            ? $translationKey
            : (str_starts_with($code, 'SERVER') ? 'errors.SERVER_ERROR' : 'errors.BAD_REQUEST');

        $message = __($key);

        return is_string($message) ? $message : $code;
    }
}
