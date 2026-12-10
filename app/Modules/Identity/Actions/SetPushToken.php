<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\UserDevice;

/**
 * PUT /me/devices/current/push-token (decision NT11). A token moved to another account on the same
 * phone is removed from the old device first, so one phone never gets another user's pushes.
 */
final class SetPushToken
{
    public function execute(UserDevice $device, ?string $token): void
    {
        if ($token !== null) {
            // Encrypted column: compare in PHP, only among devices with the same device_id.
            UserDevice::query()
                ->where('device_id', $device->device_id)
                ->whereKeyNot($device->id)
                ->whereNotNull('push_token')
                ->get()
                ->filter(fn (UserDevice $other): bool => $other->push_token === $token)
                ->each(fn (UserDevice $other) => $other->forceFill(['push_token' => null])->save());
        }

        $device->forceFill(['push_token' => $token])->save();
    }
}
