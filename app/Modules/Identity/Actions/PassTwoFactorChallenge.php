<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\TwoFactorRequiredException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\DashboardSession;
use App\Modules\Identity\Services\TwoFactorAuthenticator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** POST /admin/auth/two-factor/challenge: a TOTP or recovery code completes the sign-in. */
final readonly class PassTwoFactorChallenge
{
    public function __construct(
        private DashboardSession $dashboard,
        private TwoFactorAuthenticator $twoFactor,
    ) {}

    public function execute(?string $code, ?string $recoveryCode, Request $request): User
    {
        $user = $this->dashboard->pendingUser($request);

        if (! $user->hasTwoFactorEnabled()) {
            throw new TwoFactorRequiredException;     // must enrol first
        }

        if ($recoveryCode !== null) {
            $this->twoFactor->useRecoveryCode($user, $recoveryCode);
        } else {
            $this->twoFactor->verifyCode($user, (string) $code);
        }

        $this->dashboard->complete($request, $user);
        Log::channel('security')->info('Dashboard sign-in.', ['user_id' => $user->id]);

        return $user;
    }
}
