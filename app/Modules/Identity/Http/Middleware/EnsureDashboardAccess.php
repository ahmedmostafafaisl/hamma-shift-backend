<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\TwoFactorRequiredException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\DashboardSession;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `dashboard` for /api/v1/admin (ADR-003, ADR-004):
 * cookie session only (bearer tokens are ignored), staff only, two-factor passed in this session.
 */
final class EnsureDashboardAccess
{
    public function __construct(private readonly DashboardSession $dashboard) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? Auth::guard('web')->user() : null;

        if (! $user instanceof User || $user->status === UserStatus::Disabled) {
            throw $this->dashboard->hasPending($request) ? new TwoFactorRequiredException : new AuthenticationException;
        }

        if (! $user->isStaff()) {
            throw new AuthorizationException;
        }

        if (! $this->dashboard->isVerified($request)) {
            throw new TwoFactorRequiredException;
        }

        Auth::shouldUse('web');

        return $next($request);
    }
}
