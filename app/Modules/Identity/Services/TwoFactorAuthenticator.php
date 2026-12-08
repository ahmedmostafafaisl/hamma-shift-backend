<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Exceptions\TwoFactorInvalidException;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/**
 * ADR-003 dashboard TOTP (RFC 6238, 30-second steps, ±1 step tolerance).
 *
 * - A code can be used once: the last accepted time step is remembered per user.
 * - 10 recovery codes, stored only as keyed hashes, each usable once.
 * - 5 attempts per user per minute.
 */
final class TwoFactorAuthenticator
{
    public const RECOVERY_CODE_COUNT = 10;

    private const MAX_ATTEMPTS_PER_MINUTE = 5;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(
            (string) config('app.name'),
            (string) ($user->email ?? $user->id),
            $secret,
        );
    }

    /** Throws TwoFactorInvalidException unless $code is a current, unused TOTP code. */
    public function verifyCode(User $user, string $code): void
    {
        $this->throttle($user, function () use ($user, $code): bool {
            $secret = $user->two_factor_secret;

            if (! is_string($secret) || preg_match('/^\d{6}$/', $code) !== 1) {
                return false;
            }

            $lastStepKey = 'identity:2fa:last-step:'.$user->id;
            $last = Cache::get($lastStepKey);
            // Time steps come from the app clock (testable); ±1 step of tolerance.
            $now = intdiv(now()->getTimestamp(), 30);
            $step = $this->google2fa->verifyKey($secret, $code, 1, $now, is_int($last) ? $last : 0);

            if (! is_int($step)) {
                return false;
            }

            Cache::put($lastStepKey, $step, 300);

            return true;
        });
    }

    /** Uses up one recovery code, or throws TwoFactorInvalidException. */
    public function useRecoveryCode(User $user, string $code): void
    {
        $this->throttle($user, function () use ($user, $code): bool {
            /** @var list<string> $hashes */
            $hashes = $user->two_factor_recovery_codes ?? [];
            $hash = $this->hashRecoveryCode(strtolower(trim($code)));
            $index = array_search($hash, $hashes, true);

            if ($index === false) {
                return false;
            }

            unset($hashes[$index]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

            Log::channel('security')->notice('Two-factor recovery code used.', [
                'user_id' => $user->id, 'remaining' => count($hashes),
            ]);

            return true;
        });
    }

    /**
     * New recovery codes: returns the plain codes (shown once) and stores only their hashes.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = bin2hex(random_bytes(5)).'-'.bin2hex(random_bytes(5));
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map($this->hashRecoveryCode(...), $codes),
        ])->save();

        return $codes;
    }

    /** @param  callable(): bool  $check */
    private function throttle(User $user, callable $check): void
    {
        $key = '2fa:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS_PER_MINUTE)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }

        if (! $check()) {
            RateLimiter::hit($key, 60);
            Log::channel('security')->warning('Two-factor code rejected.', ['user_id' => $user->id]);

            throw new TwoFactorInvalidException;
        }

        RateLimiter::clear($key);
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
