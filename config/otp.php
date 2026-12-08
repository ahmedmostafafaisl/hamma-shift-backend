<?php

declare(strict_types=1);

/*
 * ADR-003 one-time codes. Values outside the safe bounds in OtpSettings are replaced by
 * the defaults (and logged), so a bad environment value can never switch protection off.
 */

return [
    // C-19: universal test code. Only honoured in local, testing and staging; never in production.
    'test_mode' => (bool) env('OTP_TEST_MODE', false),
    'test_code' => env('OTP_TEST_CODE'),

    'sms_ttl_seconds' => (int) env('OTP_SMS_TTL_SECONDS', 300),
    'email_ttl_seconds' => (int) env('OTP_EMAIL_TTL_SECONDS', 900),
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
    'max_sends_per_destination_per_hour' => (int) env('OTP_MAX_SENDS_PER_DESTINATION_PER_HOUR', 5),
    'max_requests_per_ip_per_hour' => (int) env('OTP_MAX_REQUESTS_PER_IP_PER_HOUR', 20),
];
