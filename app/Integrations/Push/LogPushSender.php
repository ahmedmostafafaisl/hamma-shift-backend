<?php

declare(strict_types=1);

namespace App\Integrations\Push;

use App\Modules\Notifications\Contracts\PushResult;
use App\Modules\Notifications\Contracts\PushSender;
use Illuminate\Support\Facades\Log;

/**
 * Local development only: logs that a push would be sent (device and notification IDs, title).
 * Never the token. Refused in production by IntegrationsServiceProvider.
 */
final class LogPushSender implements PushSender
{
    public function send(array $messages): array
    {
        $results = [];

        foreach ($messages as $message) {
            Log::channel('single')->info('[PUSH to device '.$message->deviceId.'] '.$message->title, ['notification_id' => $message->data['notification_id'] ?? null]);
            $results[] = new PushResult($message->deviceId, true);
        }

        return $results;
    }
}
