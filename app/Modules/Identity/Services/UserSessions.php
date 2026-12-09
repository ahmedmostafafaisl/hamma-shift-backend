<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Signs a user out of every device and website session, optionally keeping the current one. */
final class UserSessions
{
    public function revokeAll(User $user): void
    {
        $user->tokens()->delete();          // user_devices rows cascade
        $user->rotateSecurityStamp();       // web sessions holding the old stamp are rejected
    }

    /** ADR-003: after a contact or password change, every other device and session is signed out. */
    public function revokeOthers(User $user, Request $request): void
    {
        $current = $request->user()?->currentAccessToken();
        $tokens = $user->tokens();

        if ($current instanceof PersonalAccessToken) {
            $tokens->whereKeyNot($current->getKey());
        }

        $tokens->delete();
        $user->rotateSecurityStamp();

        // A website session making the change keeps working with the new stamp.
        if (! $current instanceof PersonalAccessToken && $request->hasSession()) {
            $request->session()->put(AuthenticationIssuer::SESSION_STAMP_KEY, $user->security_stamp);
        }
    }
}
