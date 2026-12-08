<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\UserDevice;
use Laravel\Sanctum\PersonalAccessToken;

/** DELETE /me/devices/{id}: deleting the token removes the device row and its push token. */
final class RevokeDevice
{
    public function execute(UserDevice $device): void
    {
        PersonalAccessToken::query()->whereKey($device->token_id)->delete();
    }
}
