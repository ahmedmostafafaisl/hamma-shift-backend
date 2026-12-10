<?php

declare(strict_types=1);

namespace App\Modules\Activity\Services;

use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Models\ActivitySetting;
use App\Shared\Contracts\UserDataEraser;

/** ADR-007 account deletion. Idempotent. */
final class ActivityEraser implements UserDataEraser
{
    public function erase(string $userId): void
    {
        ActivityDay::query()->where('user_id', $userId)->delete();
        ActivitySetting::query()->whereKey($userId)->delete();
    }
}
