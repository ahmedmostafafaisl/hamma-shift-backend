<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Models\NotificationPreference;

/** The owner's inbox and preferences (docs/api/notifications.md §4). */
final class ManageInbox
{
    public function markRead(Notification $notification): Notification
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    public function markAllRead(User $user): void
    {
        Notification::query()->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function delete(Notification $notification): void
    {
        $notification->delete();
    }

    public function savePreferences(User $user, bool $announcements, bool $tips): void
    {
        NotificationPreference::query()->updateOrCreate(['user_id' => $user->id], ['announcements' => $announcements, 'tips' => $tips]);
    }
}
