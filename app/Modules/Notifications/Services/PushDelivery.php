<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Contracts\PushMessage;
use App\Modules\Notifications\Contracts\PushSender;
use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Models\Notification;
use App\Shared\Contracts\PushTokenRegistry;
use Illuminate\Support\Facades\Log;

/**
 * Sends inbox entries to the owners' phones (docs/api/notifications.md §3): text in the user's
 * language, neutral text for private ones, invalid tokens forgotten. Logs carry IDs only.
 */
final readonly class PushDelivery
{
    public function __construct(
        private PushSender $sender,
        private PushTokenRegistry $tokens,
    ) {}

    /**
     * @param  list<Notification>  $notifications  at most one per user
     * @return array{pushed: int, failed: int}
     */
    public function deliver(array $notifications): array
    {
        if ($notifications === []) {
            return ['pushed' => 0, 'failed' => 0];
        }

        $byUser = [];

        foreach ($notifications as $notification) {
            $byUser[$notification->user_id] = $notification;
        }

        $userIds = array_keys($byUser);
        $locales = User::query()->whereKey($userIds)->get(['id', 'preferred_locale'])
            ->mapWithKeys(fn (User $u): array => [$u->id => $u->preferredLocale()])->all();
        $unread = Notification::query()->toBase()->whereIn('user_id', $userIds)->whereNull('read_at')
            ->groupBy('user_id')->selectRaw('user_id, count(*) as unread')->pluck('unread', 'user_id')->all();

        $messages = [];
        $deviceUser = [];   // device ID => notification

        foreach ($this->tokens->targetsFor($userIds) as $target) {
            $notification = $byUser[$target->userId];
            $locale = $locales[$target->userId] ?? 'ar';
            [$title, $body] = $notification->private
                ? [self::text('notifications::messages.private_title', $locale), self::text('notifications::messages.private_body', $locale)]
                : [(string) $notification->getTranslation('title', $locale), (string) $notification->getTranslation('body', $locale)];

            $deviceUser[$target->deviceId] = $notification;
            $messages[] = new PushMessage($target->deviceId, $target->platform, $target->token, $title, $body, [
                'notification_id' => $notification->id,
                'category' => $notification->category->value,
                'link' => $notification->link === null ? '' : (string) json_encode($notification->link),
                'badge' => (string) ($unread[$target->userId] ?? 0),
            ]);
        }

        $results = $messages === [] ? [] : $this->sender->send($messages);

        $delivered = [];
        $attempted = [];
        $counts = ['pushed' => 0, 'failed' => 0];

        foreach ($results as $result) {
            $owner = $deviceUser[$result->deviceId] ?? null;

            if ($owner !== null) {
                $attempted[$owner->id] = true;
                if ($result->delivered) {
                    $delivered[$owner->id] = true;
                }
            }

            $result->delivered ? $counts['pushed']++ : $counts['failed']++;

            if ($result->tokenInvalid) {
                $this->tokens->forget($result->deviceId);
            } elseif (! $result->delivered) {
                Log::warning('Push failed', ['device_id' => $result->deviceId, 'error_code' => $result->errorCode]);
            }
        }

        $ids = array_map(fn (Notification $n): string => $n->id, $notifications);
        $sent = array_keys($delivered);
        $failed = array_values(array_diff(array_keys($attempted), $sent));
        $none = array_values(array_diff($ids, $sent, $failed));

        foreach ([PushStatus::Sent->value => $sent, PushStatus::Failed->value => $failed, PushStatus::None->value => $none] as $status => $list) {
            if ($list !== []) {
                Notification::query()->whereKey($list)->update(['push_status' => $status]);
            }
        }

        return $counts;
    }

    private static function text(string $key, string $locale): string
    {
        $text = __($key, [], $locale);

        return is_string($text) ? $text : $key;
    }
}
