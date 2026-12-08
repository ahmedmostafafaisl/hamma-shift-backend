<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AuthenticationIssuer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Website sessions end when the user's security stamp changes (logout-all, password reset,
 * recycled phone). Runs before authentication, so a stale session is simply unauthenticated.
 */
final class EnsureSessionStampIsCurrent
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();
            $stamp = $request->session()->get(AuthenticationIssuer::SESSION_STAMP_KEY);

            if (! $user instanceof User || ! is_string($stamp) || ! hash_equals($user->security_stamp, $stamp)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return $next($request);
    }
}
