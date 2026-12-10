<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Nutrition\NullProductNutritionLookup;
use App\Integrations\Push\FakePushSender;
use App\Integrations\Push\LogPushSender;
use App\Integrations\Sms\LogSmsSender;
use App\Modules\Identity\Contracts\SmsSender;
use App\Modules\Notifications\Contracts\PushSender;
use App\Shared\Contracts\ProductNutritionLookup;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * ADR-008: binds module contracts (ports) to vendor adapters in app/Integrations, chosen by config.
 * Lives outside app/Modules and app/Shared so neither depends on a vendor.
 */
final class IntegrationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // ADR-008: barcode nutrition vendor not chosen yet (decision N9).
        $this->app->singleton(ProductNutritionLookup::class, NullProductNutritionLookup::class);

        // ADR-008 / decision NT1: real push vendor (Firebase assumed) not confirmed yet.
        $this->app->singleton(PushSender::class, function (): PushSender {
            $driver = config('services.push.driver');

            if (in_array($driver, ['log', 'fake'], true) && $this->app->isProduction()) {
                throw new LogicException('The "'.$driver.'" push driver is not allowed in production.');
            }

            return match ($driver) {
                'log' => new LogPushSender,
                'fake' => new FakePushSender,
                default => throw new LogicException('Unknown push driver ['.(is_string($driver) ? $driver : '').'].'),
            };
        });

        $this->app->singleton(SmsSender::class, function (): SmsSender {
            $driver = config('services.sms.driver');

            return match ($driver) {
                'log' => $this->app->isProduction()
                    ? throw new LogicException('The "log" SMS driver is not allowed in production.')
                    : new LogSmsSender,
                default => throw new LogicException('Unknown SMS driver ['.(is_string($driver) ? $driver : '').'].'),
            };
        });
    }
}
