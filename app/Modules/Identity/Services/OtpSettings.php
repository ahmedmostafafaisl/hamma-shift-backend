<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use Illuminate\Support\Facades\Log;

/**
 * ADR-003: OTP limits from config/otp.php, each clamped to safe bounds. A value outside its
 * bounds is replaced by the default and reported on the security log channel, so a mistyped
 * environment variable can never disable brute-force protection.
 */
final class OtpSettings
{
    /** name => [default, min, max] */
    private const BOUNDS = [
        'sms_ttl_seconds' => [300, 60, 900],
        'email_ttl_seconds' => [900, 60, 3600],
        'max_attempts' => [5, 3, 10],
        'resend_cooldown_seconds' => [60, 30, 300],
        'max_sends_per_destination_per_hour' => [5, 1, 10],
        'max_requests_per_ip_per_hour' => [20, 5, 100],
    ];

    /** @var array<string, int> */
    private array $values = [];

    public function __construct()
    {
        foreach (self::BOUNDS as $name => [$default, $min, $max]) {
            $configured = config("otp.{$name}", $default);
            $value = is_numeric($configured) ? (int) $configured : $default;

            if ($value < $min || $value > $max) {
                Log::channel('security')->warning('OTP setting outside safe bounds; default used.', [
                    'setting' => $name, 'min' => $min, 'max' => $max, 'default' => $default,
                ]);
                $value = $default;
            }

            $this->values[$name] = $value;
        }
    }

    public function smsTtlSeconds(): int
    {
        return $this->values['sms_ttl_seconds'];
    }

    public function emailTtlSeconds(): int
    {
        return $this->values['email_ttl_seconds'];
    }

    public function maxAttempts(): int
    {
        return $this->values['max_attempts'];
    }

    public function resendCooldownSeconds(): int
    {
        return $this->values['resend_cooldown_seconds'];
    }

    public function maxSendsPerDestinationPerHour(): int
    {
        return $this->values['max_sends_per_destination_per_hour'];
    }

    public function maxRequestsPerIpPerHour(): int
    {
        return $this->values['max_requests_per_ip_per_hour'];
    }
}
