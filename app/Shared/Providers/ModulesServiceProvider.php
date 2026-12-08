<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use App\Shared\Console\Commands\CheckProductionConfigCommand;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the shared kernel's console commands and every module listed in config/modules.php.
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

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckProductionConfigCommand::class,
            ]);
        }
    }
}
