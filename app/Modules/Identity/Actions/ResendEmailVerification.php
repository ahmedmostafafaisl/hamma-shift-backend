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

/** POST /auth/email/resend: sends a code only to pending sign-ups; the answer never differs. */
final readonly class ResendEmailVerification
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private OtpSettings $settings,
    ) {}

    public function execute(string $email, string $ip): int
    {
        $email = $this->contacts->email($email);
        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->status !== UserStatus::PendingVerification) {
            $this->otp->throttle(OtpPurpose::VerifyEmail, $email, $ip);

            return $this->settings->emailTtlSeconds();
        }

        return $this->otp->issue(OtpPurpose::VerifyEmail, OtpChannel::Email, $email, $ip, $user->preferredLocale(), $user->id);
    }
}
