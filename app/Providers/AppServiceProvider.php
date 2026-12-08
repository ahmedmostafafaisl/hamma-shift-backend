<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // ADR-010: catch N+1 queries, silently dropped attributes and typos in attribute names
        // everywhere except production (where they would turn a data bug into a 500).
        Model::shouldBeStrict(! $this->app->isProduction());

        // Never allow migrate:fresh / db:wipe style commands against production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Dates are values, not mutable objects: avoids accidental shared-state bugs in time maths
        // (daily totals on Asia/Riyadh time, ADR-006).
        Date::use(CarbonImmutable::class);
    }
}
