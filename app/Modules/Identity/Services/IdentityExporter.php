<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Shared\Contracts\UserDataExporter;

/** DL7: account, devices and consent history. Never secrets (password, 2FA, tokens). */
final class IdentityExporter implements UserDataExporter
{
    public function section(): string
    {
        return 'account';
    }

    public function export(string $userId): array
    {
        $user = User::query()->find($userId);

        if ($user === null) {
            return [];
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'preferred_locale' => $user->preferred_locale,
            'created_at' => $user->created_at->toIso8601ZuluString(),
            'devices' => UserDevice::query()->where('user_id', $userId)->get()->map(fn (UserDevice $d): array => [
                'platform' => $d->platform->value,
                'name' => $d->name,
                'app_version' => $d->app_version,
                'last_used_at' => $d->last_used_at?->toIso8601ZuluString(),
            ])->all(),
            'consents' => Consent::query()->where('user_id', $userId)->orderBy('granted_at')->get()->map(fn (Consent $c): array => [
                'purpose' => $c->purpose,
                'policy_version' => $c->policy_version,
                'granted_at' => $c->granted_at->toIso8601ZuluString(),
                'withdrawn_at' => $c->withdrawn_at?->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}
