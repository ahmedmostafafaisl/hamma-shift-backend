<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Shared\Exceptions\IdempotencyConflictException;
use App\Shared\Exceptions\IdempotencyInProgressException;
use App\Shared\Idempotency\IdempotencyKey;
use App\Shared\Idempotency\UnsuccessfulIdempotentResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADR-005 durable idempotency. Usage: ->middleware(['auth:sanctum', 'idempotent:sos'])
 *
 * The key row, the endpoint's own database writes and any outbox message are committed in
 * ONE transaction, so they exist together or not at all:
 *
 *   1. Look up (owner, scope, key). Found → replay the stored response, or 409 if the body differs.
 *   2. Insert the key row. A parallel request with the same key waits on the unique index and,
 *      once this one commits, gets the stored response (or 409 IDEMPOTENCY_IN_PROGRESS if it
 *      waited longer than MySQL's lock wait timeout).
 *   3. Run the endpoint. Only 2xx responses are stored; anything else rolls everything back,
 *      so the client can safely retry with the same key.
 */
final class EnsureIdempotency
{
    private const VALID_KEY = '/^[A-Za-z0-9_-]{8,64}$/';

    private const MYSQL_LOCK_WAIT_TIMEOUT = 1205;

    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        if (! in_array($request->method(), self::WRITE_METHODS, true)) {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            throw new AuthenticationException;
        }

        $owner = 'user:'.$user->getAuthIdentifier();
        $key = $this->validKey($request);
        $hash = $this->requestHash($request);

        try {
            return DB::transaction(function () use ($request, $next, $scope, $owner, $key, $hash): Response {
                $existing = $this->find($owner, $scope, $key);

                if ($existing !== null && $existing->expires_at->isFuture()) {
                    return $this->replay($existing, $hash);
                }

                $existing?->delete();   // expired but not yet pruned

                $record = IdempotencyKey::query()->create([
                    'owner' => $owner,
                    'scope' => $scope,
                    'key' => $key,
                    'request_hash' => $hash,
                    'expires_at' => now()->addHours($this->ttlHours($scope)),
                ]);

                $response = $next($request);

                if (! $response->isSuccessful()) {
                    throw new UnsuccessfulIdempotentResponse($response);   // roll back, return as-is
                }

                $body = $response->getContent();
                if ($body === false) {
                    throw new LogicException('Idempotent endpoints cannot stream responses.');
                }

                $record->forceFill([
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $body,
                    'response_content_type' => $response->headers->get('Content-Type'),
                ])->save();

                return $response;
            });
        } catch (UnsuccessfulIdempotentResponse $e) {
            return $e->response;
        } catch (UniqueConstraintViolationException) {
            // A parallel request with the same key committed first.
            $existing = $this->find($owner, $scope, $key);

            return $existing !== null ? $this->replay($existing, $hash) : throw new IdempotencyInProgressException;
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === self::MYSQL_LOCK_WAIT_TIMEOUT) {
                throw new IdempotencyInProgressException;
            }

            throw $e;
        }
    }

    private function validKey(Request $request): string
    {
        $header = (string) config('idempotency.header', 'Idempotency-Key');
        $key = $request->headers->get($header);

        if (! is_string($key) || preg_match(self::VALID_KEY, $key) !== 1) {
            $message = __('errors.fields.idempotency_key', ['header' => $header]);

            throw ValidationException::withMessages([
                $header => [is_string($message) ? $message : 'Invalid '.$header],
            ]);
        }

        return $key;
    }

    private function find(string $owner, string $scope, string $key): ?IdempotencyKey
    {
        return IdempotencyKey::query()
            ->where('owner', $owner)
            ->where('scope', $scope)
            ->where('key', $key)
            ->first();
    }

    private function replay(IdempotencyKey $stored, string $hash): Response
    {
        if (! hash_equals($stored->request_hash, $hash)) {
            throw new IdempotencyConflictException;
        }

        return new Response(
            (string) $stored->response_body,
            (int) $stored->response_status,
            [
                'Content-Type' => $stored->response_content_type ?? 'application/json',
                'Idempotent-Replayed' => 'true',
            ],
        );
    }

    private function ttlHours(string $scope): int
    {
        $scopes = config('idempotency.ttl_hours.scopes', []);   // whole map: a scope may contain dots
        $scoped = is_array($scopes) ? ($scopes[$scope] ?? null) : null;

        return (int) (is_numeric($scoped) ? $scoped : config('idempotency.ttl_hours.default', 24));
    }

    /** SHA-256 of method, path and the canonical (key-sorted) input, uploaded files by content. */
    private function requestHash(Request $request): string
    {
        $input = $this->canonical(array_merge($request->all(), $request->allFiles()));

        return hash('sha256', $request->method().' '.$request->path().' '.json_encode($input, JSON_THROW_ON_ERROR));
    }

    private function canonical(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return 'file:'.hash_file('sha256', $value->getPathname());
        }

        if (is_array($value)) {
            ksort($value);

            return array_map($this->canonical(...), $value);
        }

        return $value;
    }
}
