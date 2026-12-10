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
    'staff_invitation_subject' => 'You have been added to the Hamma Shift dashboard',
    'staff_invitation_body' => "You have been added to the Hamma Shift dashboard team.\nSign in on the dashboard with this email. If you do not have a password yet, choose \"Forgot password\" to set one. You will then set up two-factor authentication.",
    'two_factor_reset_subject' => 'Your two-factor authentication was reset',
    'two_factor_reset_body' => "An administrator reset two-factor authentication on your Hamma Shift dashboard account.\nYou will set it up again at your next sign-in. If you did not expect this, contact your administrator.",
    'notification_new_device_title' => 'New sign-in to your account',
    'notification_new_device_body' => 'Your account was signed in on :device. If this was not you, sign out that phone from Devices and contact support.',
    'notification_contact_changed_title' => 'Your account details changed',
    'notice_deletion_requested' => 'We received a request to delete your Hamma Shift account. It will be deleted after the waiting period. To keep it, sign in to the app and cancel the deletion.',
    'notice_deletion_requested_subject' => 'Your account will be deleted',
    'notice_deletion_cancelled' => 'The deletion of your Hamma Shift account was cancelled. Your account is active again.',
    'notice_deletion_cancelled_subject' => 'Account deletion cancelled',
    'export_ready_title' => 'Your data is ready',
    'export_ready_body' => 'The copy of your data you asked for is ready to download for 72 hours.',
];
