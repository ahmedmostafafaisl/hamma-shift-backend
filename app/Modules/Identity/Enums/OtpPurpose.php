<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/** A code for one purpose can never be used for another (ADR-003). */
enum OtpPurpose: string
{
    case Login = 'login';
    case VerifyEmail = 'verify_email';
    case PasswordReset = 'password_reset';
    case ChangePhone = 'change_phone';     // Step 3.3b
    case ChangeEmail = 'change_email';     // Step 3.3b
    case Confirm = 'confirm';              // Step 3.3b
}
