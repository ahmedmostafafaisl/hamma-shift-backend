<?php

declare(strict_types=1);

use App\Modules\Identity\Jobs\ErasePendingAccounts;
use App\Modules\Identity\Models\DataExport;
use App\Modules\Identity\Models\OtpCode;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Jobs\ReleaseDueBroadcasts;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Sos\Jobs\SosWatchdog;
use App\Shared\Idempotency\IdempotencyKey;
use App\Shared\Outbox\OutboxMessage;
use Illuminate\Support\Facades\Schedule;

// ADR-008: deliver outbox messages the after-commit fast path missed. Runs on one server only.
Schedule::command('outbox:relay')
    ->everyFiveSeconds()
    ->withoutOverlapping()
    ->onOneServer();

// ADR-005 / ADR-008: remove expired idempotency keys and old delivered outbox messages.
// M5: menu import files after 30 days (the reports stay). Notifications: inbox entries after 90 days.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, OutboxMessage::class, OtpCode::class, User::class, NutritionImport::class, Notification::class, DataExport::class]])
    ->hourly()
    ->onOneServer();

// Notifications: start scheduled staff announcements when they are due.
Schedule::job(new ReleaseDueBroadcasts)
    ->everyMinute()
    ->onOneServer();

// M11 (decision S7): alert when an SOS waits more than 2 minutes for an operator.
Schedule::job(new SosWatchdog)
    ->everyThirtySeconds()
    ->onOneServer();

// ADR-007 (DL4): erase accounts whose deletion grace period has ended.
Schedule::job(new ErasePendingAccounts)
    ->hourly()
    ->onOneServer();
