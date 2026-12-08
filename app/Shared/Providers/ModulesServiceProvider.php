<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Registers every module listed in config/modules.php, in order (ADR-001).
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var list<class-string<ModuleServiceProvider>> $providers */
        $providers = config('modules.providers', []);

        foreach ($providers as $provider) {
            $this->app->register($provider);
        }
    }
}
