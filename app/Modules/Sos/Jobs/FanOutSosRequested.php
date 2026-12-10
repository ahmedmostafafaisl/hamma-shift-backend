<?php

declare(strict_types=1);

namespace App\Modules\Sos\Jobs;

use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Services\SosRecipients;
use App\Shared\Outbox\OutboxJob;
use App\Shared\Outbox\OutboxMessage;
use App\Shared\Queue\Queues;

/** Outbox handler for `sos.requested` on the critical queue: SMS to emergency contacts. */
final class FanOutSosRequested extends OutboxJob
{
    public static function queueName(): string
    {
        return Queues::CRITICAL;
    }

    protected function process(OutboxMessage $message): void
    {
        $sos = SosRequest::query()->find($message->aggregate_id);

        if ($sos !== null) {
            app(SosRecipients::class)->smsToContacts($sos, 'requested');
        }
    }
}
