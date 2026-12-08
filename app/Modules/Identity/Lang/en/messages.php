<?php

declare(strict_types=1);

return [
    'otp_sms' => 'Your Hamma Shift code is :code. It expires in :minutes minutes. Do not share it with anyone.',
    'otp_mail_subject' => [
        'login' => 'Your sign-in code',
        'verify_email' => 'Confirm your email address',
        'password_reset' => 'Reset your password',
        'change_phone' => 'Confirm your new phone number',
        'change_email' => 'Confirm your new email address',
        'confirm' => 'Confirm it is you',
    ],
    'otp_mail_body' => "Your Hamma Shift code is :code.\nIt expires in :minutes minutes. If you did not request it, you can ignore this email.",
    'registration_attempt_subject' => 'Someone tried to register with your email',
    'registration_attempt_body' => "Someone tried to create a Hamma Shift account with this email address, which already has an account.\nIf it was you, sign in or reset your password. If not, you can ignore this email; your account has not changed.",
    'notice_phone_changed' => 'The phone number on your Hamma Shift account was changed. If this was not you, contact support.',
    'notice_email_changed_subject' => 'Your email address was changed',
    'notice_email_changed_body' => "The email address on your Hamma Shift account was changed.\nIf this was not you, contact support.",
];
