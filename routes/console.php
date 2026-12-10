<?php

declare(strict_types=1);

use App\Modules\Identity\Models\OtpCode;
use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Shared\Idempotency\IdempotencyKey;
use App\Shared\Outbox\OutboxMessage;
use Illuminate\Support\Facades\Schedule;

// ADR-008: deliver outbox messages the after-commit fast path missed. Runs on one server only.
Schedule::command('outbox:relay')
    ->everyFiveSeconds()
    ->withoutOverlapping()
    ->onOneServer();

// ADR-005 / ADR-008: remove expired idempotency keys and old delivered outbox messages.
// M5: menu import files after 30 days (the reports stay).
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, OutboxMessage::class, OtpCode::class, User::class, NutritionImport::class]])
    ->hourly()
    ->onOneServer();
