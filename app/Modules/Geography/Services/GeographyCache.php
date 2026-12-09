<?php

declare(strict_types=1);

namespace App\Modules\Geography\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Decision G9: city and zone layers are cached per city and language. Any dashboard change bumps
 * one version number, so every cached layer is refreshed on the next read.
 */
final class GeographyCache
{
    private const VERSION_KEY = 'geography:version';

    private const TTL_SECONDS = 300;

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function remember(string $key, Closure $build): mixed
    {
        $version = Cache::get(self::VERSION_KEY, 1);
        $locale = app()->getLocale();

        return Cache::remember("geography:v{$version}:{$key}:{$locale}", self::TTL_SECONDS, $build);
    }

    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, ((int) Cache::get(self::VERSION_KEY, 1)) + 1);
    }
}
