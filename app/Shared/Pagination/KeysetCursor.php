<?php

declare(strict_types=1);

namespace App\Shared\Pagination;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * ADR-005 app-list cursor: an opaque, URL-safe token holding the sort key of the last row.
 * Clients only pass back `meta.next_cursor`; they never build cursors.
 */
final class KeysetCursor
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 50;

    /** @param  array<string, int|float|string>  $position */
    public static function encode(array $position): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($position)), '+/', '-_'), '=');
    }

    /**
     * @param  list<string>  $keys  keys the cursor must contain
     * @return array<string, int|float|string>|null
     *
     * @throws ValidationException for a cursor that was not issued by us
     */
    public static function decode(?string $cursor, array $keys): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data) || array_diff($keys, array_keys($data)) !== []) {
            throw ValidationException::withMessages(['cursor' => __('validation.regex', ['attribute' => 'cursor'])]);
        }

        foreach ($data as $value) {
            if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
                throw ValidationException::withMessages(['cursor' => __('validation.regex', ['attribute' => 'cursor'])]);
            }
        }

        /** @var array<string, int|float|string> $data */
        return $data;
    }

    /**
     * The ADR-005 list envelope: {data, meta: {next_cursor, per_page}}.
     *
     * @param  array<int, mixed>  $data
     */
    public static function response(array $data, ?string $nextCursor, int $perPage): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => ['next_cursor' => $nextCursor, 'per_page' => $perPage],
        ]);
    }

    public static function perPage(mixed $requested): int
    {
        return max(1, min(is_numeric($requested) ? (int) $requested : self::DEFAULT_PER_PAGE, self::MAX_PER_PAGE));
    }
}
