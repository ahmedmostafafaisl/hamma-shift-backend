<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Modules\Notifications\Models\Broadcast;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Policies\BroadcastPolicy;
use App\Modules\Notifications\Policies\NotificationPolicy;
use App\Modules\Notifications\Services\DatabaseNotifier;
use App\Modules\Notifications\Services\NotificationsEraser;
use App\Shared\Contracts\Notifier;
use App\Shared\Contracts\UserDataEraser;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * Notifications: inbox, push delivery, preferences, staff announcements.
 * API contract: docs/api/notifications.md.
 */
final class NotificationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Notifications';
    }

    public function register(): void
    {
        $this->app->singleton(Notifier::class, DatabaseNotifier::class);
        $this->app->tag([NotificationsEraser::class], UserDataEraser::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(Broadcast::class, BroadcastPolicy::class);
    }
}
