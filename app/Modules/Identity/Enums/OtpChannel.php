<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

enum OtpChannel: string
{
    case Sms = 'sms';
    case Email = 'email';
}
