<?php

declare(strict_types=1);

namespace App\Modules\Activity;

use App\Modules\Activity\Services\ActivityEraser;
use App\Modules\Activity\Services\ActivityExporter;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Physical activity: daily totals from health platforms or entered by hand, step target.
 * API contract: docs/api/activity.md.
 */
final class ActivityServiceProvider extends ModuleServiceProvider
{
    /** docs/api/activity.md §5. */
    public const WRITES_PER_HOUR = 60;

    protected function moduleName(): string
    {
        return 'Activity';
    }

    public function register(): void
    {
        $this->app->tag([ActivityEraser::class], UserDataEraser::TAG);
        $this->app->tag([ActivityExporter::class], UserDataExporter::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('activity-writes', fn (Request $request) => Limit::perHour(self::WRITES_PER_HOUR)
            ->by('activity:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
