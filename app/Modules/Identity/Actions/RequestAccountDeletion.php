<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\StaffAccountException;
use App\Modules\Identity\Jobs\SendAccountNotice;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RecentAuthentication;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /me/deletion (ADR-007 step 1, DL1, DL3, DL10): needs a recent confirmation; the account
 * is disabled at once (pending_deletion), every device and session signed out, a notice sent.
 */
final readonly class RequestAccountDeletion
{
    public function __construct(
        private RecentAuthentication $recent,
        private UserSessions $sessions,
    ) {}

    public function execute(User $user, Request $request): User
    {
        $this->recent->ensureRecent($request);

        if ($user->isStaff()) {
            throw new StaffAccountException;
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'status' => UserStatus::PendingDeletion,
                'deletion_requested_at' => now(),
                'deletion_due_at' => now()->addDays(max(1, (int) config('identity.deletion_grace_days', 14))),
                'deletion_cancel_token' => null,
                'deletion_cancel_expires_at' => null,
            ])->save();

            $this->sessions->revokeAll($user);
        });

        SendAccountNotice::dispatch($user->phone, $user->phone === null ? $user->email : null, 'deletion_requested', $user->preferredLocale())->afterCommit();

        return $user;
    }
}
