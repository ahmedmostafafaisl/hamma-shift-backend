<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Shared\Contracts\HasPreferredLocale;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADR-006: locale for /api/* requests, limited to the launch languages:
 *   1. Accept-Language, when sent;
 *   2. otherwise the preferred language of the user owning the bearer token (Flutter);
 *   3. otherwise Arabic.
 *
 * The token is only used to read a language; authentication still happens in auth:sanctum.
 */
final class SetLocaleFromRequest
{
    /** First entry is the default and fallback. */
    public const SUPPORTED = ['ar', 'en'];

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $locale = blank($request->header('Accept-Language'))
            ? $this->tokenOwnerLocale($request) ?? self::SUPPORTED[0]
            // Symfony returns the best supported match, or the first supported locale when nothing matches.
            : $request->getPreferredLanguage(self::SUPPORTED) ?? self::SUPPORTED[0];

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);

        return $response;
    }

    private function tokenOwnerLocale(Request $request): ?string
    {
        $bearer = $request->bearerToken();

        if ($bearer === null || $bearer === '') {
            return null;
        }

        $owner = PersonalAccessToken::findToken($bearer)?->tokenable;
        $locale = $owner instanceof HasPreferredLocale ? $owner->preferredLocale() : null;

        return in_array($locale, self::SUPPORTED, true) ? $locale : null;
    }
}
