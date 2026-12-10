<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Notifications\PushMessage;
use App\Shared\Notifications\PushResult;

/**
 * ADR-008 push contract. Adapters in app/Integrations/Push: `log` (local only), `fake` (tests);
 * the real vendor (Firebase assumed) when confirmed (decision NT1). SOS (M11) reuses it.
 */
interface PushSender
{
    /**
     * @param  list<PushMessage>  $messages
     * @return list<PushResult> one per message
     */
    public function send(array $messages): array;
}
