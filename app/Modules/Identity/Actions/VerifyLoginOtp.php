<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDisabledException;
use App\Modules\Identity\Exceptions\TermsNotAcceptedException;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\PendingDeletionGate;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /auth/otp/verify: signs in, or signs up when the phone is new (ADR-003).
 *
 * Recycled numbers (decision D4): a phone-only account that has been inactive longer than
 * identity.recycled_phone_days is retired when someone signs in with its phone, and a fresh
 * account is created, so a new owner of the number never sees the previous owner's data.
 */
final readonly class VerifyLoginOtp
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private AuthenticationIssuer $issuer,
        private UserSessions $sessions,
        private PendingDeletionGate $deletionGate,
    ) {}

    public function execute(
        string $phone,
        string $code,
        ?DeviceData $device,
        bool $termsAccepted,
        string $locale,
        Request $request,
    ): LoginResult {
        $phone = $this->contacts->phone($phone);
        $otp = $this->otp->verify(OtpPurpose::Login, $phone, $code);

        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null && $this->isRecycled($user)) {
            $user = $this->retire($user, $phone);
        }

        if ($user?->status === UserStatus::Disabled) {
            throw new AccountDisabledException;
        }

        if ($user?->status === UserStatus::PendingDeletion) {
            $this->otp->consume($otp);       // the code cannot be used twice
            $this->deletionGate->check($user);
        }

        if ($user === null && ! $termsAccepted) {
            throw new TermsNotAcceptedException;    // the code stays valid so the app can retry
        }

        $isNewUser = $user === null;

        $user = DB::transaction(function () use ($otp, $user, $phone, $locale): User {
            $this->otp->consume($otp);

            if ($user !== null) {
                $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now(), 'last_active_at' => now()])->save();

                return $user;
            }

            $user = User::query()->create([
                'phone' => $phone,
                'phone_verified_at' => now(),
                'preferred_locale' => $locale,
                'status' => UserStatus::Active,
                'last_active_at' => now(),
            ]);
            $user->assignRole('user');
            $user->consents()->create([
                'purpose' => Consent::TERMS_PRIVACY,
                'policy_version' => (string) config('identity.terms_version'),
                'granted_at' => now(),
                'channel' => 'phone_signup',
            ]);

            return $user;
        });

        return $this->issuer->issue($user, $request, $device, $isNewUser);
    }

    private function isRecycled(User $user): bool
    {
        $days = max(30, (int) config('identity.recycled_phone_days', 180));

        return $user->email === null
            && $user->status !== UserStatus::Disabled
            && $user->status !== UserStatus::PendingDeletion
            && ($user->last_active_at ?? $user->created_at)->lt(now()->subDays($days));
    }

    /** Releases the phone from the old account and disables it; its sessions end. */
    private function retire(User $user, string $phone): null
    {
        DB::transaction(function () use ($user, $phone): void {
            $user->forceFill([
                'phone' => null,
                'phone_verified_at' => null,
                'previous_phone_hash' => $this->otp->hash($phone),
                'status' => UserStatus::Disabled,
            ])->save();
            $this->sessions->revokeAll($user);
        });

        return null;
    }
}
