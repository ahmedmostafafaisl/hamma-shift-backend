<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/** The two contacts an account can have (ADR-003: phone and email are verified the same way). */
enum ContactKind: string
{
    case Phone = 'phone';
    case Email = 'email';

    public function column(): string
    {
        return $this->value;
    }

    public function verifiedColumn(): string
    {
        return $this->value.'_verified_at';
    }

    public function channel(): OtpChannel
    {
        return $this === self::Phone ? OtpChannel::Sms : OtpChannel::Email;
    }

    public function changePurpose(): OtpPurpose
    {
        return $this === self::Phone ? OtpPurpose::ChangePhone : OtpPurpose::ChangeEmail;
    }

    public function other(): self
    {
        return $this === self::Phone ? self::Email : self::Phone;
    }
}
