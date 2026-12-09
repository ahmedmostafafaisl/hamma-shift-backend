<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ADR-003 dashboard sign-in in two stages.
 *
 * After the password the session only remembers a pending user (for 10 minutes); the user is
 * NOT signed in, so no endpoint, app or admin, accepts the session yet. Passing the TOTP challenge
 * signs the user in and marks the session as two-factor verified. There is no "remember device".
 */
final readonly class DashboardSession
{
    public const PENDING_KEY = 'identity.dashboard.pending';

    public const VERIFIED_KEY = 'identity.dashboard.two_factor_at';

    private const PENDING_SECONDS = 600;

    public function __construct(private RecentAuthentication $recent) {}

    public function startPending(Request $request, User $user): void
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        $request->session()->regenerate();
        $request->session()->put(self::PENDING_KEY, ['user_id' => $user->id, 'at' => now()->getTimestamp()]);
    }

    public function hasPending(Request $request): bool
    {
        return $request->hasSession() && $this->pendingUserId($request) !== null;
    }

    /** The user who passed the password step, or 401 when there is none (or it expired). */
    public function pendingUser(Request $request): User
    {
        $id = $request->hasSession() ? $this->pendingUserId($request) : null;
        $user = $id === null ? null : User::query()->find($id);

        return $user ?? throw new AuthenticationException;
    }

    public function complete(Request $request, User $user): void
    {
        $session = $request->session();
        $session->forget(self::PENDING_KEY);

        Auth::guard('web')->login($user);
        $session->regenerate();
        $session->put(AuthenticationIssuer::SESSION_STAMP_KEY, $user->security_stamp);
        $session->put(self::VERIFIED_KEY, now()->getTimestamp());
        $this->recent->markConfirmed($request);

        $user->forceFill(['last_active_at' => now()])->save();
    }

    public function isVerified(Request $request): bool
    {
        return $request->hasSession() && is_int($request->session()->get(self::VERIFIED_KEY));
    }

    private function pendingUserId(Request $request): ?string
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        if (! is_array($pending) || ! is_string($pending['user_id'] ?? null) || ! is_int($pending['at'] ?? null)) {
            return null;
        }

        return $pending['at'] > now()->getTimestamp() - self::PENDING_SECONDS ? $pending['user_id'] : null;
    }
}
