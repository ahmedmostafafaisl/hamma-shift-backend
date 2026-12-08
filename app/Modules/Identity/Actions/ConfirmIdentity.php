<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Exceptions\OtpInvalidException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\RecentAuthentication;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** POST /me/confirm (decision D3): password or confirmation code opens the 15-minute window. */
final readonly class ConfirmIdentity
{
    public function __construct(
        private OtpService $otp,
        private RecentAuthentication $recent,
    ) {}

    public function execute(User $user, ?string $password, ?string $code, Request $request): void
    {
        if ($password !== null) {
            $this->checkPassword($user, $password);
        } else {
            $kind = RequestConfirmationOtp::confirmationContact($user) ?? throw new OtpInvalidException;
            $otp = $this->otp->verify(OtpPurpose::Confirm, (string) $user->getAttribute($kind->column()), (string) $code);

            if ($otp->user_id !== $user->id) {
                throw new OtpInvalidException;
            }

            $this->otp->consume($otp);
        }

        $this->recent->markConfirmed($request);
    }

    private function checkPassword(User $user, string $password): void
    {
        $key = 'confirm:'.$user->id;
        $max = max(1, (int) config('identity.login_max_attempts_per_minute', 5));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        if (! is_string($user->password) || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
        }

        RateLimiter::clear($key);
    }
}
