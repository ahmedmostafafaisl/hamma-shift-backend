<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Exceptions\OtpExpiredException;
use App\Modules\Identity\Exceptions\OtpInvalidException;
use App\Modules\Identity\Exceptions\OtpResendTooSoonException;
use App\Modules\Identity\Exceptions\OtpTooManyAttemptsException;
use App\Modules\Identity\Jobs\SendOtpCode;
use App\Modules\Identity\Models\OtpCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * ADR-003 one-time codes, shared by every Identity action that sends or checks a code.
 *
 * - Codes and destinations are stored only as keyed hashes (HMAC with the app key).
 * - A code is bound to its purpose and destination, expires, and is single use.
 * - Wrong attempts are counted under a row lock in their own transaction, so parallel guesses
 *   cannot exceed the limit and the count survives the request failing.
 * - Rate limits (resend cooldown, per destination per hour, per IP per hour) are applied the same
 *   way whether or not an account exists, so they reveal nothing (decision D2).
 */
final class OtpService
{
    private const CODE_DIGITS = 6;

    public function __construct(
        private readonly OtpSettings $settings,
        private readonly TestOtp $testOtp,
    ) {}

    /**
     * Applies the rate limits without sending anything. Used on paths that must look identical
     * to a real send (unknown account, already verified email).
     */
    public function throttle(OtpPurpose $purpose, string $destination, string $ip): void
    {
        $destinationHash = $this->hash($destination);

        $cooldownKey = "otp:cooldown:{$purpose->value}:{$destinationHash}";
        $destinationKey = "otp:destination:{$destinationHash}";
        $ipKey = 'otp:ip:'.$this->hash($ip);

        foreach ([
            [$cooldownKey, 1],
            [$destinationKey, $this->settings->maxSendsPerDestinationPerHour()],
            [$ipKey, $this->settings->maxRequestsPerIpPerHour()],
        ] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new OtpResendTooSoonException(RateLimiter::availableIn($key));
            }
        }

        RateLimiter::hit($cooldownKey, $this->settings->resendCooldownSeconds());
        RateLimiter::hit($destinationKey, 3600);
        RateLimiter::hit($ipKey, 3600);
    }

    /**
     * Throttles, stores a new code (older unused codes for the same purpose and destination stop
     * working) and queues its delivery. Returns the lifetime in seconds.
     */
    public function issue(
        OtpPurpose $purpose,
        OtpChannel $channel,
        string $destination,
        string $ip,
        string $locale,
        ?string $userId = null,
    ): int {
        $this->throttle($purpose, $destination, $ip);

        $destinationHash = $this->hash($destination);
        $code = str_pad((string) random_int(0, 10 ** self::CODE_DIGITS - 1), self::CODE_DIGITS, '0', STR_PAD_LEFT);
        $ttl = $channel === OtpChannel::Sms ? $this->settings->smsTtlSeconds() : $this->settings->emailTtlSeconds();

        DB::transaction(function () use ($purpose, $channel, $destinationHash, $code, $ttl, $userId): void {
            OtpCode::query()
                ->where('destination_hash', $destinationHash)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            OtpCode::query()->create([
                'destination_hash' => $destinationHash,
                'channel' => $channel,
                'purpose' => $purpose,
                'code_hash' => $this->codeHash($purpose, $destinationHash, $code),
                'user_id' => $userId,
                'attempts' => 0,
                'expires_at' => now()->addSeconds($ttl),
                'created_at' => now(),
            ]);
        });

        SendOtpCode::dispatch($channel, $purpose, $destination, $code, $locale, intdiv($ttl, 60));

        return $ttl;
    }

    /**
     * Checks a code without using it up, so the caller can still refuse the request (e.g. terms
     * not accepted) and let the user try again. Call consume() before changing any data.
     */
    public function verify(OtpPurpose $purpose, string $destination, string $code): OtpCode
    {
        $destinationHash = $this->hash($destination);

        /** @var array{0: string, 1: OtpCode|null} $result */
        $result = DB::transaction(function () use ($purpose, $destinationHash, $code): array {
            $otp = OtpCode::query()
                ->where('destination_hash', $destinationHash)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return ['invalid', null];
            }

            if ($otp->expires_at->isPast()) {
                return ['expired', null];
            }

            if ($otp->attempts >= $this->settings->maxAttempts()) {
                return ['locked', null];
            }

            $valid = $this->testOtp->accepts($code)
                || hash_equals($otp->code_hash, $this->codeHash($purpose, $destinationHash, $code));

            if ($valid) {
                return ['valid', $otp];
            }

            $otp->increment('attempts');

            return [$otp->attempts >= $this->settings->maxAttempts() ? 'locked' : 'invalid', null];
        });

        return match ($result[0]) {
            'valid' => $result[1] ?? throw new OtpInvalidException,
            'expired' => throw new OtpExpiredException,
            'locked' => throw new OtpTooManyAttemptsException,
            default => throw new OtpInvalidException,
        };
    }

    /** Marks a verified code as used. Exactly one caller wins if two requests race. */
    public function consume(OtpCode $otp): void
    {
        $used = OtpCode::query()
            ->whereKey($otp->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($used !== 1) {
            throw new OtpInvalidException;
        }
    }

    /** Keyed hash of a contact or IP, so none is stored in clear text. */
    public function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->key());
    }

    private function codeHash(OtpPurpose $purpose, string $destinationHash, string $code): string
    {
        return hash_hmac('sha256', $purpose->value.'|'.$destinationHash.'|'.$code, $this->key());
    }

    private function key(): string
    {
        return (string) config('app.key');
    }
}
