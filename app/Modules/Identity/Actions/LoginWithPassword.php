<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDisabledException;
use App\Modules\Identity\Exceptions\EmailNotVerifiedException;
use App\Modules\Identity\Services\AuthenticationIssuer;
use App\Modules\Identity\Services\PasswordCredentials;
use App\Modules\Identity\Services\PendingDeletionGate;
use Illuminate\Http\Request;

/** POST /auth/login (email + password). Account state is only revealed after a correct password. */
final readonly class LoginWithPassword
{
    public function __construct(
        private PasswordCredentials $credentials,
        private AuthenticationIssuer $issuer,
        private PendingDeletionGate $deletionGate,
    ) {}

    public function execute(string $email, string $password, ?DeviceData $device, Request $request): LoginResult
    {
        $user = $this->credentials->verify($email, $password, (string) $request->ip());

        if ($user->status === UserStatus::Disabled) {
            throw new AccountDisabledException;
        }

        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException;
        }

        $this->deletionGate->check($user);

        $user->forceFill(['last_active_at' => now()])->save();

        return $this->issuer->issue($user, $request, $device, false);
    }
}
