<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Console\ReplayDeletionsCommand;
use App\Modules\Identity\Http\Middleware\EnsureDashboardAccess;
use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use App\Modules\Identity\Policies\DataExportPolicy;
use App\Modules\Identity\Policies\RolePolicy;
use App\Modules\Identity\Policies\StaffPolicy;
use App\Modules\Identity\Policies\UserDevicePolicy;
use App\Modules\Identity\Services\DevicePushTokens;
use App\Modules\Identity\Services\IdentityExporter;
use App\Modules\Identity\Services\OtpSettings;
use App\Shared\Contracts\OwnedByUser;
use App\Shared\Contracts\PushTokenRegistry;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/**
 * M1 Identity: accounts, sign-in (OTP, email + password), devices and consents (ADR-003, ADR-004).
 * API contract: docs/api/identity.md.
 */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Identity';
    }

    public function register(): void
    {
        $this->app->singleton(OtpSettings::class);
        $this->app->singleton(PushTokenRegistry::class, DevicePushTokens::class);
        $this->app->tag([IdentityExporter::class], UserDataExporter::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        // ADR-004: ownership policies; super_admin passes every check (its actions are audited).
        Gate::policy(UserDevice::class, UserDevicePolicy::class);
        Gate::policy(DataExport::class, DataExportPolicy::class);
        Gate::policy(User::class, StaffPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        // Owner-only records (OwnedByUser) are never bypassed: their policy always decides.
        Gate::before(function ($user, string $ability, array $arguments): ?bool {
            if (($arguments[0] ?? null) instanceof OwnedByUser) {
                return null;
            }

            return $user instanceof User && $user->hasRole('super_admin') ? true : null;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReplayDeletionsCommand::class]);
        }

        // ADR-003/004: /api/v1/admin routes accept only 2FA-verified staff sessions.
        $this->app->make(Router::class)->aliasMiddleware('dashboard', EnsureDashboardAccess::class);

        // C-19: the test OTP flag is ignored in production; still warn (at most once a day).
        if ($this->app->isProduction() && config('otp.test_mode') === true) {
            if (Cache::add('identity:test-otp-warning', true, now()->addDay())) {
                Log::channel('security')->warning('OTP_TEST_MODE is enabled in production; it is ignored. Switch it off.');
            }
        }
    }
}
