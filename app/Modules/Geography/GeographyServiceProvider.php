<?php

declare(strict_types=1);

namespace App\Modules\Geography;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Modules\Geography\Policies\GeographyPolicy;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Geography\Services\GeographyLocator;
use App\Shared\Contracts\CityLocator;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * M3 Geography: cities, zones (and geofences), points of interest (ADR-002).
 * API contract: docs/api/geography.md.
 */
final class GeographyServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Geography';
    }

    public function register(): void
    {
        $this->app->singleton(GeographyCache::class);
        $this->app->singleton(CityLocator::class, GeographyLocator::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(City::class, GeographyPolicy::class);
        Gate::policy(Zone::class, GeographyPolicy::class);
        Gate::policy(PointOfInterest::class, GeographyPolicy::class);
    }
}
