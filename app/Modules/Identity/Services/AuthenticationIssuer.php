<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\DeviceData;
use App\Modules\Identity\Data\LoginResult;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * ADR-003 decision D1: Flutter (a `device` object) gets one Sanctum token per device; the
 * website (stateful first-party request) gets a cookie session and no token.
 */
final class AuthenticationIssuer
{
    public const SESSION_STAMP_KEY = 'identity.security_stamp';

    public function issue(User $user, Request $request, ?DeviceData $device, bool $isNewUser): LoginResult
    {
        if ($device !== null) {
            return $this->issueDeviceToken($user, $device, $isNewUser);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_STAMP_KEY, $user->security_stamp);
        $request->session()->put(RecentAuthentication::SESSION_KEY, now()->getTimestamp());

        return new LoginResult($user, $isNewUser);
    }

    /** Signing in again on the same device replaces its previous token. */
    private function issueDeviceToken(User $user, DeviceData $device, bool $isNewUser): LoginResult
    {
        $expiresAt = now()->addDays(max(1, (int) config('identity.token_ttl_days', 90)));

        $token = DB::transaction(function () use ($user, $device, $expiresAt) {
            $previous = UserDevice::query()
                ->where('user_id', $user->id)
                ->where('device_id', $device->id)
                ->first();

            if ($previous !== null) {
                // Cascades to the user_devices row.
                PersonalAccessToken::query()->whereKey($previous->token_id)->delete();
            }

            $token = $user->createToken('device:'.$device->platform->value, ['app'], $expiresAt);

            UserDevice::query()->create([
                'user_id' => $user->id,
                'token_id' => $token->accessToken->getKey(),
                'device_id' => $device->id,
                'platform' => $device->platform,
                'name' => $device->name,
                'app_version' => $device->appVersion,
                'last_used_at' => now(),
            ]);

            return $token;
        });

        return new LoginResult($user, $isNewUser, $token->plainTextToken, $expiresAt);
    }
}
