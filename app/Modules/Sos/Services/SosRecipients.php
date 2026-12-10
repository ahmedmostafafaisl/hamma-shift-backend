<?php

declare(strict_types=1);

namespace App\Modules\Sos\Services;

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Modules\Sos\Jobs\SendSosPush;
use App\Modules\Sos\Jobs\SendSosSms;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\PushTokenRegistry;

/**
 * Creates one sos_notifications row per recipient, channel and event (insert-or-ignore on the
 * unique key, so a re-delivered outbox message adds nobody twice) and queues one job per row.
 */
final readonly class SosRecipients
{
    public function __construct(private PushTokenRegistry $tokens) {}

    /** ADR-007: contacts only with the emergency_contacts consent; never medical data. */
    public function smsToContacts(SosRequest $sos, string $event): void
    {
        $user = $sos->user_id === null ? null : User::query()->find($sos->user_id);

        if ($user === null || ! $user->hasConsent(ConsentPurpose::EmergencyContacts)) {
            return;
        }

        $ids = EmergencyContact::query()->where('user_id', $user->id)->orderBy('position')->pluck('id')->all();
        $this->queue($sos, $event, 'sms', 'contact', array_map('strval', $ids));
    }

    /** Decision S8: the closing SMS goes only to contacts who got the first one. */
    public function smsToNotifiedContacts(SosRequest $sos, string $event): void
    {
        $ids = SosNotification::query()->where('sos_id', $sos->id)->where('event', 'requested')->where('channel', 'sms')
            ->where('status', 'sent')->whereNotNull('recipient_id')->pluck('recipient_id')->all();
        $this->queue($sos, $event, 'sms', 'contact', array_map('strval', $ids));
    }

    public function pushToUser(SosRequest $sos, string $event): void
    {
        if ($sos->user_id === null) {
            return;
        }

        $devices = array_map(fn ($t): string => $t->deviceId, $this->tokens->targetsFor([$sos->user_id]));
        $this->queue($sos, $event, 'push', 'device', $devices);
    }

    /** @param  array<int, string>  $recipientIds */
    private function queue(SosRequest $sos, string $event, string $channel, string $type, array $recipientIds): void
    {
        if ($recipientIds === []) {
            return;
        }

        $now = now();
        SosNotification::query()->insertOrIgnore(array_map(fn (string $id): array => [
            'sos_id' => $sos->id, 'event' => $event, 'channel' => $channel, 'recipient_type' => $type,
            'recipient_id' => $id, 'status' => 'pending', 'attempts' => 0, 'created_at' => $now, 'updated_at' => $now,
        ], $recipientIds));

        $rows = SosNotification::query()->where('sos_id', $sos->id)->where('event', $event)->where('channel', $channel)
            ->whereIn('recipient_id', $recipientIds)->where('status', 'pending')->pluck('id');

        foreach ($rows as $id) {
            $channel === 'sms'
                ? SendSosSms::dispatch((int) $id)->afterCommit()
                : SendSosPush::dispatch((int) $id)->afterCommit();
        }
    }
}
