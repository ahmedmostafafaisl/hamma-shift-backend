<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\TwoFactorAlreadyEnabledException;
use App\Modules\Identity\Services\DashboardSession;
use App\Modules\Identity\Services\TwoFactorAuthenticator;
use Illuminate\Http\Request;

/** POST /admin/auth/two-factor/enroll: a new secret, until the first confirmation. */
final readonly class EnrollTwoFactor
{
    public function __construct(
        private DashboardSession $dashboard,
        private TwoFactorAuthenticator $twoFactor,
    ) {}

    /** @return array{secret: string, otpauth_uri: string} */
    public function execute(Request $request): array
    {
        $user = $this->dashboard->pendingUser($request);

        if ($user->hasTwoFactorEnabled()) {
            throw new TwoFactorAlreadyEnabledException;
        }

        $secret = $this->twoFactor->newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => null])->save();

        return ['secret' => $secret, 'otpauth_uri' => $this->twoFactor->otpauthUri($user, $secret)];
    }
}
