<?php

declare(strict_types=1);

use App\Modules\Sos\Jobs\FanOutSosRequested;
use App\Modules\Sos\Jobs\FanOutSosStatusChanged;

/*
 * ADR-008 transactional outbox for critical events.
 */

return [
    // Message type => OutboxJob subclass that handles it. Modules add their handlers here,
    // e.g. 'sos.requested' => App\Modules\Sos\Jobs\FanOutSosRequest::class (Phase 1, SOS module).
    'handlers' => [
        'sos.requested' => FanOutSosRequested::class,
        'sos.status_changed' => FanOutSosStatusChanged::class,
    ],

    // The relay leaves messages alone for this long, giving the after-commit fast path time to deliver.
    'relay_after_seconds' => 5,

    // Log a critical alert when any message has waited longer than this (ADR-008: SOS alert after 30 s).
    'alert_after_seconds' => 30,

    // Messages the relay handles per run.
    'relay_batch_size' => 100,

    // Delivered messages are pruned after this many days.
    'retention_days' => 7,
];
