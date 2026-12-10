<?php

declare(strict_types=1);

namespace App\Modules\Sos\Jobs;

use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Services\SosRecipients;
use App\Shared\Outbox\OutboxJob;
use App\Shared\Outbox\OutboxMessage;
use App\Shared\Queue\Queues;

/**
 * Outbox handler for `sos.status_changed`: push to the user when acknowledged; push to the user
 * and a closing SMS to contacts already told (S8) when closed or cancelled.
 */
final class FanOutSosStatusChanged extends OutboxJob
{
    public static function queueName(): string
    {
        return Queues::CRITICAL;
    }

    protected function process(OutboxMessage $message): void
    {
        $sos = SosRequest::query()->find($message->aggregate_id);
        $status = SosStatus::tryFrom((string) ($message->payload['status'] ?? ''));

        if ($sos === null || $status === null) {
            return;
        }

        $recipients = app(SosRecipients::class);

        if ($status === SosStatus::Acknowledged) {
            $recipients->pushToUser($sos, 'acknowledged');

            return;
        }

        if ($status !== SosStatus::Cancelled) {
            $recipients->pushToUser($sos, 'closed');   // the user cancelled it themselves otherwise
        }

        $recipients->smsToNotifiedContacts($sos, 'closed');
    }
}
