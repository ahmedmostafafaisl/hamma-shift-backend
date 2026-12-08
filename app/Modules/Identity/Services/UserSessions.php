<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;

/** Signs a user out everywhere: deletes every device token and invalidates every web session. */
final class UserSessions
{
    public function revokeAll(User $user): void
    {
        $user->tokens()->delete();          // user_devices rows cascade
        $user->rotateSecurityStamp();       // web sessions holding the old stamp are rejected
    }
}
