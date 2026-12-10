<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

/** One push to one phone. Title and body are already in the user's language; no health data. */
final readonly class PushMessage
{
    /** @param  array<string, string>  $data  notification_id, link (JSON), badge */
    public function __construct(
        public string $deviceId,
        public string $platform,
        public string $token,
        public string $title,
        public string $body,
        public array $data,
    ) {}
}
