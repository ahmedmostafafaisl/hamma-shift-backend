<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile;

use App\Modules\HealthProfile\Listeners\DeleteDataOnConsentWithdrawn;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\HealthProfile\Policies\EmergencyContactPolicy;
use App\Modules\HealthProfile\Services\HealthEnergyProfileProvider;
use App\Modules\HealthProfile\Services\HealthMedicalSummary;
use App\Modules\HealthProfile\Services\HealthProfileEraser;
use App\Modules\HealthProfile\Services\HealthProfileExporter;
use App\Modules\Identity\Events\ConsentWithdrawn;
use App\Shared\Contracts\EnergyProfileProvider;
use App\Shared\Contracts\MedicalSummaryProvider;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Health\HealthDataRegistry;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

/**
 * M2 Health profile: profile, emergency contacts, consent effects (ADR-007).
 * API contract: docs/api/health-profile.md.
 */
final class HealthProfileServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'HealthProfile';
    }

    public function register(): void
    {
        $this->app->tag([HealthProfileEraser::class], UserDataEraser::TAG);
        $this->app->tag([HealthProfileExporter::class], UserDataExporter::TAG);
        $this->app->singleton(EnergyProfileProvider::class, HealthEnergyProfileProvider::class);
        $this->app->singleton(MedicalSummaryProvider::class, HealthMedicalSummary::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(EmergencyContact::class, EmergencyContactPolicy::class);

        // Synchronous on purpose: runs inside the withdrawal transaction (ADR-007).
        Event::listen(ConsentWithdrawn::class, DeleteDataOnConsentWithdrawn::class);

        $this->app->make(HealthDataRegistry::class)->register(HealthProfile::class);
    }
}
