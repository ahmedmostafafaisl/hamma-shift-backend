<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\Category;

/** Decision NT6. */
final class BroadcastPolicy
{
    public function send(User $user, ?Category $category = null): bool
    {
        if (! $user->checkPermissionTo('notifications.send')) {
            return false;
        }

        return $category !== Category::Safety || $user->checkPermissionTo('notifications.safety');
    }
}
