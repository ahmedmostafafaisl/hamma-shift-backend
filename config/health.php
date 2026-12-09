<?php

declare(strict_types=1);

/*
 * ADR-007: sensitive health data is encrypted with its own key, never APP_KEY.
 * Generate one with `php artisan health:key`. Rotation: put the old key in
 * HEALTH_DATA_PREVIOUS_KEYS (comma separated), set the new key, run `php artisan health:reencrypt`,
 * check the counts, then remove the old key.
 */

return [
    'key' => env('HEALTH_DATA_KEY'),

    'previous_keys' => array_values(array_filter(
        explode(',', (string) env('HEALTH_DATA_PREVIOUS_KEYS', '')),
        fn (string $key): bool => trim($key) !== '',
    )),

    'cipher' => 'AES-256-GCM',
];
