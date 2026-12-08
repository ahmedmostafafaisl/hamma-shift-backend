<?php

declare(strict_types=1);

/*
 * ADR-005: durable idempotency (MySQL). Endpoints opt in with the route middleware
 * `idempotent:{scope}`, e.g. Route::post('sos', ...)->middleware('idempotent:sos').
 *
 * Stored responses must never contain health data (ADR-007): an SOS response returns
 * its ID, status and timestamps only.
 */

return [
    'header' => 'Idempotency-Key',

    // How long a stored response is replayed, in hours.
    'ttl_hours' => [
        'default' => 24,
        'scopes' => [
            'sos' => 24 * 30,   // ADR-005: SOS keys kept 30 days
        ],
    ],
];
