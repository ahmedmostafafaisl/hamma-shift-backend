<?php

declare(strict_types=1);

namespace App\Modules\Sos;

use App\Modules\Sos\Models\SosRequest;
use App\Modules\Sos\Policies\SosPolicy;
use App\Modules\Sos\Services\SosEraser;
use App\Modules\Sos\Services\SosExporter;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Health\HealthDataRegistry;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * M11 SOS: emergency requests, operator queue, consented medical snapshot, contact alerts.
 * API contract: docs/api/sos.md. Outbox handlers are mapped in config/outbox.php.
 */
final class SosServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Sos';
    }

    public function register(): void
    {
        $this->app->tag([SosEraser::class], UserDataEraser::TAG);
        $this->app->tag([SosExporter::class], UserDataExporter::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(SosRequest::class, SosPolicy::class);

        // health:reencrypt rotates medical snapshots with the rest of the health data.
        $this->app->make(HealthDataRegistry::class)->register(SosRequest::class);
    }
}
