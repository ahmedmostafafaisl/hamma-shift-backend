<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Jobs\SendNotificationPush;
use App\Modules\Notifications\Models\Notification;
use App\Shared\Contracts\Notifier;
use App\Shared\Notifications\NotificationMessage;

/** The shared Notifier (docs/api/notifications.md §6): inbox row now, push on `high` after commit. */
final readonly class DatabaseNotifier implements Notifier
{
    public function __construct(private Preferences $preferences) {}

    public function notify(string $userId, NotificationMessage $message): ?string
    {
        $category = Category::from($message->category);

        if (! $this->preferences->allows($userId, $category)) {
            return null;
        }

        $render = fn (string $key, string $locale): string => self::text($key, $message->parameters, $locale);

        $notification = Notification::query()->create([
            'user_id' => $userId,
            'category' => $category,
            'type' => $message->type,
            'title' => ['ar' => $render($message->titleKey, 'ar'), 'en' => $render($message->titleKey, 'en')],
            'body' => ['ar' => $render($message->bodyKey, 'ar'), 'en' => $render($message->bodyKey, 'en')],
            'link' => $message->link,
            'private' => $message->private,
            'push_status' => PushStatus::Queued,
        ]);

        SendNotificationPush::dispatch($notification->id)->afterCommit();

        return $notification->id;
    }

    /** @param  array<string, string>  $parameters */
    private static function text(string $key, array $parameters, string $locale): string
    {
        $text = __($key, $parameters, $locale);

        return is_string($text) ? $text : $key;
    }
}
