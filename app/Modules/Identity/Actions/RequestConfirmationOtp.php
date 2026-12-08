<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Exceptions\LastVerifiedContactException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\OtpService;

/**
 * POST /me/confirm/otp (decision D3): sends a confirmation code to a verified contact, the email
 * when it is verified, otherwise the phone.
 */
final readonly class RequestConfirmationOtp
{
    public function __construct(private OtpService $otp) {}

    public function execute(User $user, string $ip): int
    {
        $kind = self::confirmationContact($user) ?? throw new LastVerifiedContactException;

        return $this->otp->issue(
            OtpPurpose::Confirm,
            $kind->channel(),
            (string) $user->getAttribute($kind->column()),
            $ip,
            $user->preferredLocale(),
            $user->id,
        );
    }

    public static function confirmationContact(User $user): ?ContactKind
    {
        foreach ([ContactKind::Email, ContactKind::Phone] as $kind) {
            if ($user->getAttribute($kind->column()) !== null && $user->getAttribute($kind->verifiedColumn()) !== null) {
                return $kind;
            }
        }

        return null;
    }
}
