<?php

declare(strict_types=1);

namespace App\Shared\Notifications;

/** One phone that can receive pushes. The token is a secret: never log it. */
final readonly class PushTarget
{
    public function __construct(
        public string $deviceId,
        public string $userId,
        public string $platform,
        public string $token,
    ) {}
}
