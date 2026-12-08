<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps users.last_active_at roughly current (at most one write per user per hour). Used by
 * the recycled-phone rule (decision D4) and unverified-account pruning.
 */
final class TouchLastActive
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = Auth::hasUser() ? Auth::user() : null;

        if ($user instanceof User && ($user->last_active_at === null || $user->last_active_at->lt(now()->subHour()))) {
            User::query()->whereKey($user->id)->update(['last_active_at' => now()]);
        }

        return $response;
    }
}
