<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\Notification;
use App\Shared\Contracts\UserDataExporter;

/** DL7: the inbox and the notification preferences. */
final readonly class NotificationsExporter implements UserDataExporter
{
    public function __construct(private Preferences $preferences) {}

    public function section(): string
    {
        return 'notifications';
    }

    public function export(string $userId): array
    {
        return [
            'preferences' => $this->preferences->of($userId),
            'inbox' => Notification::query()->where('user_id', $userId)->orderBy('id')->get()->map(fn (Notification $n): array => [
                'category' => $n->category->value,
                'title' => $n->getTranslations('title'),
                'body' => $n->getTranslations('body'),
                'read_at' => $n->read_at?->toIso8601ZuluString(),
                'created_at' => $n->created_at?->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}
