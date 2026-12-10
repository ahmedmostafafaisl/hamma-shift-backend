<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDeletionPendingException;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;

/**
 * DL2: a correct sign-in to an account pending deletion does not sign in; it answers
 * ACCOUNT_DELETION_PENDING with a 15-minute, single-use token to cancel the deletion.
 */
final class PendingDeletionGate
{
    public const TOKEN_MINUTES = 15;

    public function check(User $user): void
    {
        if ($user->status !== UserStatus::PendingDeletion) {
            return;
        }

        $token = Str::random(48);
        $user->forceFill([
            'deletion_cancel_token' => hash('sha256', $token),
            'deletion_cancel_expires_at' => now()->addMinutes(self::TOKEN_MINUTES),
        ])->save();

        throw new AccountDeletionPendingException([
            'deletion_at' => $user->deletion_due_at?->toIso8601ZuluString(),
            'cancel_token' => $token,
        ]);
    }
}
