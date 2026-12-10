<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\UserDevice;
use App\Shared\Contracts\PushTokenRegistry;
use App\Shared\Notifications\PushTarget;

/** Decision NT11: Identity keeps the (encrypted) push tokens; Notifications reads them here. */
final class DevicePushTokens implements PushTokenRegistry
{
    public function targetsFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $targets = [];

        foreach (UserDevice::query()->whereIn('user_id', $userIds)->whereNotNull('push_token')->get() as $device) {
            if (is_string($device->push_token) && $device->push_token !== '') {
                $targets[] = new PushTarget($device->id, $device->user_id, $device->platform->value, $device->push_token);
            }
        }

        return $targets;
    }

    public function forget(string $deviceId): void
    {
        UserDevice::query()->whereKey($deviceId)->update(['push_token' => null]);
    }
}
