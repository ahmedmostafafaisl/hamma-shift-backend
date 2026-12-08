<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDisabledException;
use App\Modules\Identity\Exceptions\EmailNotVerifiedException;
use App\Modules\Identity\Services\DashboardSession;
use App\Modules\Identity\Services\PasswordCredentials;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * POST /admin/auth/login: password step of the dashboard login. Staff only, sessions only
 * (tokens are refused, ADR-004). Returns which two-factor step comes next.
 */
final readonly class StartDashboardLogin
{
    public const ENROLLMENT_REQUIRED = 'enrollment_required';

    public const CHALLENGE_REQUIRED = 'challenge_required';

    public function __construct(
        private PasswordCredentials $credentials,
        private DashboardSession $dashboard,
    ) {}

    public function execute(string $email, string $password, Request $request): string
    {
        if (! $request->hasSession()) {
            throw new AuthorizationException;   // not a first-party dashboard request
        }

        $user = $this->credentials->verify($email, $password, (string) $request->ip());

        if ($user->status === UserStatus::Disabled) {
            throw new AccountDisabledException;
        }

        if (! $user->isStaff()) {
            throw new AuthorizationException;
        }

        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException;
        }

        $this->dashboard->startPending($request, $user);

        return $user->hasTwoFactorEnabled() ? self::CHALLENGE_REQUIRED : self::ENROLLMENT_REQUIRED;
    }
}
