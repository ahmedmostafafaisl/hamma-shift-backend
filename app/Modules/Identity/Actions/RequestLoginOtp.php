<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;

/** POST /auth/otp/request: same answer whether or not the phone has an account. */
final readonly class RequestLoginOtp
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
    ) {}

    public function execute(string $phone, string $ip, string $locale): int
    {
        return $this->otp->issue(OtpPurpose::Login, OtpChannel::Sms, $this->contacts->phone($phone), $ip, $locale);
    }
}
