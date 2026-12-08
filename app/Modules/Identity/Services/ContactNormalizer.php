<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use Propaganistas\LaravelPhone\PhoneNumber;

/**
 * One canonical form per contact so lookups, uniqueness and OTP hashes always agree:
 * phones as E.164 (Saudi national numbers accepted), emails trimmed and lower-cased.
 */
final class ContactNormalizer
{
    public function phone(string $phone): string
    {
        return (new PhoneNumber(trim($phone), 'SA'))->formatE164();
    }

    public function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
