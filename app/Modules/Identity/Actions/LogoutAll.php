<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Http\Request;

/** POST /auth/logout-all: ends every device token and web session of the user. */
final readonly class LogoutAll
{
    public function __construct(
        private UserSessions $sessions,
        private Logout $logout,
    ) {}

    public function execute(User $user, Request $request): void
    {
        $this->logout->execute($request);
        $this->sessions->revokeAll($user);
    }
}
