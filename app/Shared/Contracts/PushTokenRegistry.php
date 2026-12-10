<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Notifications\PushTarget;

/** Push tokens of signed-in phones (decision NT11). Implemented by Identity, which owns them. */
interface PushTokenRegistry
{
    /**
     * @param  list<string>  $userIds
     * @return list<PushTarget>
     */
    public function targetsFor(array $userIds): array;

    /** The provider rejected the token: forget it. */
    public function forget(string $deviceId): void;
}
