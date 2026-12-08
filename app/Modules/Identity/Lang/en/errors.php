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
];
