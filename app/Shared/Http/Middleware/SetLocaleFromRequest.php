<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ADR-006: locale for /api/* requests comes from Accept-Language, limited to the
 * launch languages, falling back to Arabic.
 *
 * Step 3.3 (Identity) adds the signed-in user's preferred_locale between the header
 * and the default.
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

        // Symfony returns the best supported match, or the first supported locale when nothing matches.
        $locale = $request->getPreferredLanguage(self::SUPPORTED) ?? self::SUPPORTED[0];

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);
        $response->setVary('Accept-Language', false);

        return $response;
    }
}
