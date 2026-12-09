<?php

declare(strict_types=1);

namespace App\Modules\Outlets;

use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHourException;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Policies\OutletPolicy;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * M4 Outlet directory: outlets, branches, hours, photos, badges, search (ADR-002).
 * API contract: docs/api/outlets.md.
 */
final class OutletsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Outlets';
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Outlet::class, OutletPolicy::class);
        Gate::policy(Branch::class, OutletPolicy::class);
        Gate::policy(BranchHourException::class, OutletPolicy::class);
    }
}
