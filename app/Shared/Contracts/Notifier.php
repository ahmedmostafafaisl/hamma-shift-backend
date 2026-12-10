<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Notifications\NotificationMessage;

/**
 * Notify one user: inbox plus push (docs/api/notifications.md §6). Implemented by the
 * Notifications module. Safe inside a transaction: the push is queued after commit.
 */
interface Notifier
{
    /** @return string|null the notification ID, or null when the user turned the category off */
    public function notify(string $userId, NotificationMessage $message): ?string;
}
