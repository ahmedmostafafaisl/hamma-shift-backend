<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;

/** PATCH /me: name and preferred language. Text is stored as typed (ADR-006). */
final class UpdateProfile
{
    /** @param  array{name?: string|null, preferred_locale?: string}  $data */
    public function execute(User $user, array $data): User
    {
        $user->fill(array_intersect_key($data, array_flip(['name', 'preferred_locale'])))->save();

        return $user;
    }
}
