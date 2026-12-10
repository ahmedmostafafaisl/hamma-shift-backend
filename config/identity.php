<?php

declare(strict_types=1);

/*
 * Identity module settings (ADR-003, ADR-007). Periods marked "legal" are pending legal review.
 */

return [
    // Flutter device tokens (ADR-003).
    'token_ttl_days' => (int) env('IDENTITY_TOKEN_TTL_DAYS', 90),

    // Recycled phone numbers: a phone-only account inactive this long is retired on the next OTP
    // sign-in with that phone, which starts a fresh account (ADR-003, decision D4). Legal.
    'recycled_phone_days' => (int) env('IDENTITY_RECYCLED_PHONE_DAYS', 180),

    // Email sign-ups never verified are pruned after this many days (ADR-003). Legal.
    'unverified_account_days' => (int) env('IDENTITY_UNVERIFIED_ACCOUNT_DAYS', 7),

    // ADR-007 / DL11: days between a deletion request and erasure. Pending legal review.
    'deletion_grace_days' => (int) env('ACCOUNT_DELETION_GRACE_DAYS', 14),

    // DL9: hours a data export stays downloadable.
    'export_hours' => (int) env('ACCOUNT_EXPORT_HOURS', 72),

    // Version of the terms and privacy notice users accept at sign-up (ADR-007).
    'terms_version' => env('IDENTITY_TERMS_VERSION', '2026-12-01'),

    // ADR-007: version of each consent text (texts pending legal review). Changing a version makes
    // the apps ask the user again; existing grants stay valid until then.
    'consent_versions' => [
        'health_profile' => env('IDENTITY_CONSENT_HEALTH_PROFILE_VERSION', '2026-12-01'),
        'sos_share' => env('IDENTITY_CONSENT_SOS_SHARE_VERSION', '2026-12-01'),
        'emergency_contacts' => env('IDENTITY_CONSENT_EMERGENCY_CONTACTS_VERSION', '2026-12-01'),
    ],

    // Password sign-in attempts per email and IP per minute.
    'login_max_attempts_per_minute' => 5,
];
