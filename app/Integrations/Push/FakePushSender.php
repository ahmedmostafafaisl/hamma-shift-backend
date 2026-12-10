<?php

declare(strict_types=1);

namespace App\Integrations\Push;

use App\Modules\Notifications\Contracts\PushMessage;
use App\Modules\Notifications\Contracts\PushResult;
use App\Modules\Notifications\Contracts\PushSender;

/** ADR-008 fake for tests: records messages; tokens listed in $invalidTokens are rejected. */
final class FakePushSender implements PushSender
{
    /** @var list<PushMessage> */
    public array $sent = [];

    /** @var list<string> */
    public array $invalidTokens = [];

    /** @var list<string> */
    public array $failingTokens = [];

    public function send(array $messages): array
    {
        $results = [];

        foreach ($messages as $message) {
            $invalid = in_array($message->token, $this->invalidTokens, true);
            $failing = in_array($message->token, $this->failingTokens, true);

            if (! $invalid && ! $failing) {
                $this->sent[] = $message;
            }

            $results[] = new PushResult($message->deviceId, ! $invalid && ! $failing, $invalid, $invalid ? 'UNREGISTERED' : ($failing ? 'UNAVAILABLE' : null));
        }

        return $results;
    }
}
