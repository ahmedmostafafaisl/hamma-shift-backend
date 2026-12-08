<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\AccountDisabledException;
use App\Modules\Identity\Exceptions\OtpInvalidException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST /auth/email/verify: activates an email sign-up and signs it in. */
final readonly class VerifyEmail
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private AuthenticationIssuer $issuer,
    ) {}

    public function execute(string $email, string $code, ?DeviceData $device, Request $request): LoginResult
    {
        $email = $this->contacts->email($email);
        $otp = $this->otp->verify(OtpPurpose::VerifyEmail, $email, $code);

        $user = User::query()->where('email', $email)->first();

        if ($user === null || $otp->user_id !== $user->id) {
            throw new OtpInvalidException;
        }

        if ($user->status === UserStatus::Disabled) {
            throw new AccountDisabledException;
        }

        $isNewUser = $user->status === UserStatus::PendingVerification;

        DB::transaction(function () use ($otp, $user): void {
            $this->otp->consume($otp);
            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'status' => UserStatus::Active,
                'last_active_at' => now(),
            ])->save();
        });

        return $this->issuer->issue($user, $request, $device, $isNewUser);
    }
}
