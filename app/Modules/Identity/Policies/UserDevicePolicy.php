<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Auth\Access\Response;

/** ADR-004 ownership: only the owner can remove a device; others get a 404, not a 403. */
final class UserDevicePolicy
{
    public function delete(User $user, UserDevice $device): Response
    {
        return $device->ownerId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
