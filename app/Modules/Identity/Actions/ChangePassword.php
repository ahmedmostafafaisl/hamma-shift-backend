<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\EmailRequiredForPasswordException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RecentAuthentication;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PUT /me/password: sets or changes the password; every other device and session is signed out. */
final readonly class ChangePassword
{
    public function __construct(
        private RecentAuthentication $recent,
        private UserSessions $sessions,
    ) {}

    public function execute(User $user, string $password, Request $request): void
    {
        $this->recent->ensureRecent($request);

        if (! $user->hasVerifiedEmail()) {
            throw new EmailRequiredForPasswordException;
        }

        DB::transaction(function () use ($user, $password, $request): void {
            $user->forceFill(['password' => $password])->save();
            $this->sessions->revokeOthers($user, $request);
        });
    }
}
