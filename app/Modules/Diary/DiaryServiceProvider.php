<?php

declare(strict_types=1);

namespace App\Modules\Diary;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\WaterEntry;
use App\Modules\Diary\Policies\DiaryEntryPolicy;
use App\Modules\Diary\Services\DiaryEraser;
use App\Modules\Diary\Services\DiaryExporter;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * M7 Food diary: entries, daily totals and budget, water, settings.
 * API contract: docs/api/diary.md.
 */
final class DiaryServiceProvider extends ModuleServiceProvider
{
    /** docs/api/diary.md §6. */
    public const WRITES_PER_HOUR = 120;

    protected function moduleName(): string
    {
        return 'Diary';
    }

    public function register(): void
    {
        $this->app->tag([DiaryEraser::class], UserDataEraser::TAG);
        $this->app->tag([DiaryExporter::class], UserDataExporter::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(DiaryEntry::class, DiaryEntryPolicy::class);
        Gate::policy(WaterEntry::class, DiaryEntryPolicy::class);

        RateLimiter::for('diary-writes', fn (Request $request) => Limit::perHour(self::WRITES_PER_HOUR)
            ->by('diary:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
