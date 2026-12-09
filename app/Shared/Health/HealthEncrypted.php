<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * ADR-007 cast for sensitive health columns, encrypted with the health key.
 *
 * Usage: HealthEncrypted::class (string), HealthEncrypted::class.':float', HealthEncrypted::class.':json'.
 * Columns are TEXT; they can't be searched, sorted or indexed (accepted in ADR-007).
 *
 * @implements CastsAttributes<mixed, mixed>
 */
final class HealthEncrypted implements CastsAttributes
{
    public const TYPES = ['string', 'float', 'int', 'json'];

    private readonly string $type;

    public function __construct(string $type = 'string')
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown health cast type [{$type}].");
        }

        $this->type = $type;
    }

    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null) {
            return null;
        }

        $plain = app(HealthEncrypter::class)->decrypt((string) $value);

        return match ($this->type) {
            'float' => (float) $plain,
            'int' => (int) $plain,
            'json' => json_decode($plain, true, 16, JSON_THROW_ON_ERROR),
            default => $plain,
        };
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $plain = match ($this->type) {
            'json' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            default => is_scalar($value) ? (string) $value : throw new InvalidArgumentException("Health field [{$key}] must be scalar."),
        };

        return app(HealthEncrypter::class)->encrypt($plain);
    }
}
