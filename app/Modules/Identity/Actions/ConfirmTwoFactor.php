<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\TwoFactorAlreadyEnabledException;
use App\Modules\Identity\Services\DashboardSession;
use App\Modules\Identity\Services\TwoFactorAuthenticator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * POST /admin/auth/two-factor/confirm: the first valid code enables 2FA, returns the recovery
 * codes (shown once) and completes the sign-in.
 */
final readonly class ConfirmTwoFactor
{
    public function __construct(
        private DashboardSession $dashboard,
        private TwoFactorAuthenticator $twoFactor,
    ) {}

    /** @return list<string> */
    public function execute(string $code, Request $request): array
    {
        $user = $this->dashboard->pendingUser($request);

        if ($user->hasTwoFactorEnabled()) {
            throw new TwoFactorAlreadyEnabledException;
        }

        $this->twoFactor->verifyCode($user, $code);

        $codes = DB::transaction(function () use ($user): array {
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();

            return $this->twoFactor->regenerateRecoveryCodes($user);
        });

        $this->dashboard->complete($request, $user);
        Log::channel('security')->info('Two-factor authentication enabled.', ['user_id' => $user->id]);

        return $codes;
    }
}
