<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\TermsNotAcceptedException;
use App\Modules\Identity\Mail\RegistrationAttemptMail;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * POST /auth/register (decision D2). The answer is the same whether or not the email is taken:
 * - new email: a pending account is created and a verification code is emailed;
 * - pending (never verified) account: its details are replaced and a new code is sent;
 * - verified account: nothing changes; its owner is emailed that someone tried to register.
 * Rate limits apply on every path.
 */
final readonly class RegisterWithEmail
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private OtpSettings $settings,
    ) {}

    public function execute(string $name, string $email, string $password, bool $termsAccepted, string $locale, string $ip): int
    {
        if (! $termsAccepted) {
            throw new TermsNotAcceptedException;
        }

        $email = $this->contacts->email($email);
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null && $existing->status !== UserStatus::PendingVerification) {
            $this->otp->throttle(OtpPurpose::VerifyEmail, $email, $ip);

            if ($existing->status === UserStatus::Active) {
                Mail::to($email)->locale($existing->preferredLocale())->queue(new RegistrationAttemptMail);
            }

            return $this->settings->emailTtlSeconds();
        }

        $user = DB::transaction(function () use ($existing, $name, $email, $password, $locale): User {
            $attributes = ['name' => $name, 'password' => $password, 'preferred_locale' => $locale];

            if ($existing !== null) {
                $existing->forceFill($attributes)->save();

                return $existing;
            }

            $user = User::query()->create($attributes + [
                'email' => $email,
                'status' => UserStatus::PendingVerification,
            ]);
            $user->assignRole('user');
            $user->consents()->create([
                'purpose' => Consent::TERMS_PRIVACY,
                'policy_version' => (string) config('identity.terms_version'),
                'granted_at' => now(),
                'channel' => 'email_signup',
            ]);

            return $user;
        });

        return $this->otp->issue(OtpPurpose::VerifyEmail, OtpChannel::Email, $email, $ip, $locale, $user->id);
    }
}
