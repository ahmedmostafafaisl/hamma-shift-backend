<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDisabledException;
use App\Modules\Identity\Exceptions\EmailNotVerifiedException;
use App\Modules\Identity\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /auth/login (email + password).
 *
 * Unknown emails still run a hash check, so response time does not reveal whether an account
 * exists. Account state (unverified, disabled) is only revealed after a correct password.
 */
final readonly class LoginWithPassword
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private AuthenticationIssuer $issuer,
    ) {}

    public function execute(string $email, string $password, ?DeviceData $device, Request $request): LoginResult
    {
        $email = $this->contacts->email($email);
        $key = 'login:'.$this->otp->hash($email.'|'.$request->ip());
        $max = max(1, (int) config('identity.login_max_attempts_per_minute', 5));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $retryAfter = RateLimiter::availableIn($key);

            throw new ThrottleRequestsException(headers: ['Retry-After' => (string) $retryAfter]);
        }

        $user = User::query()->where('email', $email)->first();
        $hash = $user?->password;

        if (! is_string($hash)) {
            Hash::check($password, Hash::make('dummy-password-for-timing'));
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
        }

        if (! Hash::check($password, $hash)) {
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
        }

        RateLimiter::clear($key);

        if ($user->status === UserStatus::Disabled) {
            throw new AccountDisabledException;
        }

        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException;
        }

        if (Hash::needsRehash($hash)) {
            $user->forceFill(['password' => $password])->save();
        }

        $user->forceFill(['last_active_at' => now()])->save();

        return $this->issuer->issue($user, $request, $device, false);
    }
}
