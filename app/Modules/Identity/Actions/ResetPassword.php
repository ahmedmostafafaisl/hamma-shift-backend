<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Exceptions\OtpInvalidException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\UserSessions;
use Illuminate\Support\Facades\DB;

/** POST /auth/password/reset: sets a new password and signs out every device and session. */
final readonly class ResetPassword
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private UserSessions $sessions,
    ) {}

    public function execute(?string $email, ?string $phone, string $code, string $password): void
    {
        [$destination, $column] = $email !== null
            ? [$this->contacts->email($email), 'email']
            : [$this->contacts->phone((string) $phone), 'phone'];

        $otp = $this->otp->verify(OtpPurpose::PasswordReset, $destination, $code);
        $user = User::query()->where($column, $destination)->first();

        if ($user === null || $otp->user_id !== $user->id) {
            throw new OtpInvalidException;
        }

        DB::transaction(function () use ($otp, $user, $password): void {
            $this->otp->consume($otp);
            $user->forceFill(['password' => $password])->save();
            $this->sessions->revokeAll($user);
        });
    }
}
