<?php

declare(strict_types=1);

// Identity error messages (English). Keys are the stable error codes (docs/api/identity.md).
return [
    'OTP_INVALID' => 'The code is not correct. Please check it and try again.',
    'OTP_EXPIRED' => 'The code has expired. Please request a new one.',
    'OTP_TOO_MANY_ATTEMPTS' => 'Too many wrong attempts. Please request a new code.',
    'OTP_RESEND_TOO_SOON' => 'Please wait before requesting another code.',
    'INVALID_CREDENTIALS' => 'The email or password is not correct.',
    'EMAIL_NOT_VERIFIED' => 'Please verify your email address first.',
    'ACCOUNT_DISABLED' => 'This account is disabled. Please contact support.',
    'TERMS_NOT_ACCEPTED' => 'Please accept the terms of use and privacy policy to continue.',
    'EMAIL_REQUIRED_FOR_PASSWORD' => 'Add and verify an email address before setting a password.',
    'REAUTHENTICATION_REQUIRED' => 'Please confirm it is you before making this change.',
    'CONTACT_UNAVAILABLE' => 'This phone number or email cannot be used. Please try another one.',
    'LAST_VERIFIED_CONTACT' => 'You need at least one verified phone number or email. Add another one first.',
    'TWO_FACTOR_REQUIRED' => 'Two-factor authentication is required to continue.',
    'TWO_FACTOR_INVALID' => 'The authentication code is not correct.',
    'TWO_FACTOR_ALREADY_ENABLED' => 'Two-factor authentication is already set up for this account.',
    'STAFF_ALREADY_EXISTS' => 'This person is already a staff member.',
    'LAST_SUPER_ADMIN' => 'The last active super admin cannot be disabled or lose that role.',
    'CANNOT_CHANGE_OWN_ACCESS' => 'You cannot change your own roles or status.',
    'ROLE_REQUIRES_SUPER_ADMIN' => 'Only a super admin can manage admin and super admin roles.',
    'CONSENT_VERSION_OUTDATED' => 'A newer version of this consent text is available. Please review it and try again.',
    'ACCOUNT_DELETION_PENDING' => 'This account is scheduled for deletion. You can cancel the deletion to keep using it.',
    'CANCEL_TOKEN_INVALID' => 'This cancellation link has expired. Sign in again to cancel the deletion.',
    'STAFF_ACCOUNT' => 'Staff accounts cannot be deleted here. Ask an administrator to remove your roles first.',
    'EXPORT_TOO_SOON' => 'You can request one copy of your data every 24 hours.',
];
