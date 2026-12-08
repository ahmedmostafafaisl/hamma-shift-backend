<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\OtpSettings;

/**
 * POST /auth/password/forgot (email or phone). A code is sent only to an active account that
 * has a verified email (a password requires one); every other case gets the same answer.
 */
final readonly class RequestPasswordReset
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private OtpSettings $settings,
    ) {}

    public function execute(?string $email, ?string $phone, string $ip, string $locale): int
    {
        [$channel, $destination, $column] = $email !== null
            ? [OtpChannel::Email, $this->contacts->email($email), 'email']
            : [OtpChannel::Sms, $this->contacts->phone((string) $phone), 'phone'];

        $user = User::query()->where($column, $destination)->first();

        $eligible = $user !== null
            && $user->status === UserStatus::Active
            && $user->hasVerifiedEmail()
            && ($channel === OtpChannel::Email || $user->phone_verified_at !== null);

        if (! $eligible) {
            $this->otp->throttle(OtpPurpose::PasswordReset, $destination, $ip);

            return $channel === OtpChannel::Sms ? $this->settings->smsTtlSeconds() : $this->settings->emailTtlSeconds();
        }

        return $this->otp->issue(OtpPurpose::PasswordReset, $channel, $destination, $ip, $user->preferredLocale(), $user->id);
    }
}
