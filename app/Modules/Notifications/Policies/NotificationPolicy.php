<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Auth\Access\Response;

/** ADR-004: an inbox entry belongs to its owner only; anyone else gets a 404. */
final class NotificationPolicy
{
    public function update(User $user, Notification $notification): Response
    {
        return $notification->ownerId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Notification $notification): Response
    {
        return $this->update($user, $notification);
    }
}
