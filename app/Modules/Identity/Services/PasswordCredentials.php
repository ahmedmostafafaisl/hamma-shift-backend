<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Email + password check shared by the app and dashboard logins.
 *
 * Unknown emails still run a hash check, so response time does not reveal whether an account
 * exists. Attempts are limited per email and IP.
 */
final readonly class PasswordCredentials
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
    ) {}

    public function verify(string $email, string $password, string $ip): User
    {
        $email = $this->contacts->email($email);
        $key = 'login:'.$this->otp->hash($email.'|'.$ip);
        $max = max(1, (int) config('identity.login_max_attempts_per_minute', 5));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        $user = User::query()->where('email', $email)->first();
        $hash = $user?->password;

        if ($user === null || ! is_string($hash)) {
            Hash::check($password, Hash::make('dummy-password-for-timing'));
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
        }

        if (! Hash::check($password, $hash)) {
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
        }

        RateLimiter::clear($key);

        if (Hash::needsRehash($hash)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }
}
