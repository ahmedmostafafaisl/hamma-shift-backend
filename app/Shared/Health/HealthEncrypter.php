<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * ADR-007: encrypter for sensitive health data, keyed by HEALTH_DATA_KEY (never APP_KEY).
 * Values encrypted with a previous key still decrypt, so keys can be rotated.
 */
final class HealthEncrypter
{
    private ?Encrypter $encrypter = null;

    public function encrypt(string $value): string
    {
        return $this->encrypter()->encryptString($value);
    }

    public function decrypt(string $payload): string
    {
        return $this->encrypter()->decryptString($payload);
    }

    /** Decoded 32-byte key from a "base64:..." value. */
    public static function parseKey(string $key): string
    {
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        if (! is_string($raw) || strlen($raw) !== 32) {
            throw new RuntimeException('HEALTH_DATA_KEY must be a 32-byte key. Run "php artisan health:key".');
        }

        return $raw;
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }

        $key = config('health.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('HEALTH_DATA_KEY is not set. Run "php artisan health:key".');
        }

        $cipher = (string) config('health.cipher', 'AES-256-GCM');
        /** @var list<string> $previous */
        $previous = config('health.previous_keys', []);

        return $this->encrypter = (new Encrypter(self::parseKey($key), $cipher))
            ->previousKeys(array_map(self::parseKey(...), $previous));
    }
}
