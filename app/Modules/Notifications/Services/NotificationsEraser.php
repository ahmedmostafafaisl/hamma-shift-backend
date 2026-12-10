<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Shared\Contracts\UserDataEraser;

/** ADR-007 account deletion: the user's inbox and preferences. Idempotent. */
final class NotificationsEraser implements UserDataEraser
{
    public function erase(string $userId): void
    {
        Notification::query()->where('user_id', $userId)->delete();
        NotificationPreference::query()->whereKey($userId)->delete();
    }
}
