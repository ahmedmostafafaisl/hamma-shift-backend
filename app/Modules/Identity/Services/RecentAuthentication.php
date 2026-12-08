<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Exceptions\ReauthenticationRequiredException;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * ADR-003 / decision D3: sensitive changes need an authentication within the last 15 minutes.
 *
 * Recent means: the token was issued, or the session signed in, less than 15 minutes ago; or
 * POST /me/confirm succeeded on this token or session in the last 15 minutes. The window is kept
 * server-side (cache per token, session per website session) and never crosses devices.
 */
final class RecentAuthentication
{
    public const WINDOW_SECONDS = 900;

    public const SESSION_KEY = 'identity.confirmed_at';

    public function isRecent(Request $request): bool
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $issuedAt = $token->getAttribute('created_at');

            return ($issuedAt instanceof DateTimeInterface && $issuedAt > now()->subSeconds(self::WINDOW_SECONDS))
                || Cache::has($this->tokenKey($token));
        }

        if (! $request->hasSession()) {
            return false;
        }

        $confirmedAt = $request->session()->get(self::SESSION_KEY);

        return is_int($confirmedAt) && $confirmedAt > now()->getTimestamp() - self::WINDOW_SECONDS;
    }

    public function ensureRecent(Request $request): void
    {
        if (! $this->isRecent($request)) {
            throw new ReauthenticationRequiredException;
        }
    }

    public function markConfirmed(Request $request): void
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            Cache::put($this->tokenKey($token), true, self::WINDOW_SECONDS);

            return;
        }

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, now()->getTimestamp());
        }
    }

    private function tokenKey(PersonalAccessToken $token): string
    {
        return 'identity:confirmed:token:'.$token->getKey();
    }
}
