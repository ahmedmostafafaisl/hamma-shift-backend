<?php

declare(strict_types=1);

namespace App\Integrations\Sms;

use App\Modules\Identity\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

/**
 * Local development only: writes the SMS to the log so developers can read codes.
 * IntegrationsServiceProvider refuses to bind it in production (C-19: codes never in production logs).
 */
final class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::channel('single')->info('[SMS to ***'.substr($phone, -4).'] '.$message);
    }
}
