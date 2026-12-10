<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ADR-008: SMS adapter. "log" is for local development only and refused in production;
    // the real vendor (decision D5) is added as another driver.
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],

    // ADR-008 / decision NT1: push adapter. "log" (local) and "fake" (tests) are refused in
    // production; the real vendor (Firebase assumed) is added as another driver.
    'push' => [
        'driver' => env('PUSH_DRIVER', 'log'),
    ],

];
