<?php

declare(strict_types=1);

namespace App\Shared\Providers;

use App\Shared\Console\Commands\CheckProductionConfigCommand;
use App\Shared\Health\Console\GenerateHealthKeyCommand;
use App\Shared\Health\Console\ReencryptHealthDataCommand;
use App\Shared\Health\HealthAccessLogger;
use App\Shared\Health\HealthDataRegistry;
use App\Shared\Health\HealthEncrypter;
use App\Shared\Outbox\Console\RelayOutboxCommand;
use App\Shared\Outbox\Outbox;
use App\Shared\Outbox\OutboxDispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * Shared kernel (M0): services and console commands every module relies on.
 * Registered before ModulesServiceProvider in bootstrap/providers.php.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OutboxDispatcher::class);
        $this->app->singleton(Outbox::class);
        $this->app->singleton(HealthEncrypter::class);
        $this->app->singleton(HealthDataRegistry::class);
        $this->app->singleton(HealthAccessLogger::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckProductionConfigCommand::class,
                RelayOutboxCommand::class,
                GenerateHealthKeyCommand::class,
                ReencryptHealthDataCommand::class,
            ]);
        }
    }
}
