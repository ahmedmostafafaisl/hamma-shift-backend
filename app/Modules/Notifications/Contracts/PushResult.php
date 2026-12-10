<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

final readonly class PushResult
{
    public function __construct(
        public string $deviceId,
        public bool $delivered,
        public bool $tokenInvalid = false,   // unregistered or malformed: forget the token
        public ?string $errorCode = null,    // provider code, never the token or the text
    ) {}
}
