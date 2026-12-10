<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;

/*
 * Food diary test helpers.
 */

/** @return array{0: User, 1: string} a user and their device token */
function diaryUser(string $role = 'user'): array
{
    $user = User::factory()->create();
    $user->syncRoles($role === 'user' ? ['user'] : ['user', $role]);

    return [$user, deviceToken($user, 'device-'.Str::lower(Str::random(12)))];
}

/** @param  array<string, string>  $extra */
function diaryHeaders(string $token, ?string $key = null, array $extra = []): array
{
    return asBearer($token, ['Idempotency-Key' => $key ?? (string) Str::uuid()] + $extra);
}
