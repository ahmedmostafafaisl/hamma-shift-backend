<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for every module in app/Modules/{Module} (ADR-001).
 *
 * Loads, when present:
 *   Routes/app.php      → /api/v1/app/...      route names "app.*"      (website + Flutter)
 *   Routes/admin.php    → /api/v1/admin/...    route names "admin.*"    (dashboard staff)
 *   Routes/partner.php  → /api/v1/partner/...  route names "partner.*"  (dashboard partners, Phase 2)
 *   Database/Migrations
 *   Lang                → translation namespace = module name in snake case
 *
 * Authentication, 2FA and locale middleware for each group are added by the
 * Shared kernel (Step 3.2) and Identity module (Step 3.3), not here.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** The module's folder name under app/Modules, e.g. "Identity". */
    abstract protected function moduleName(): string;

    public function boot(): void
    {
        $this->loadModuleRoutes();

        if (is_dir($migrations = $this->modulePath('Database/Migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }

        if (is_dir($lang = $this->modulePath('Lang'))) {
            $this->loadTranslationsFrom($lang, str($this->moduleName())->snake()->toString());
        }
    }

    protected function modulePath(string $path = ''): string
    {
        return app_path('Modules/'.$this->moduleName().($path !== '' ? '/'.$path : ''));
    }

    private function loadModuleRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $groups = [
            'app' => 'api/v1/app',
            'admin' => 'api/v1/admin',
            'partner' => 'api/v1/partner',
        ];

        foreach ($groups as $group => $prefix) {
            $file = $this->modulePath("Routes/{$group}.php");

            if (is_file($file)) {
                Route::middleware('api')
                    ->prefix($prefix)
                    ->name("{$group}.")
                    ->group($file);
            }
        }
    }
}
