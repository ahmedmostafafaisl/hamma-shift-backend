<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Diary\Models\WaterEntry;
use App\Shared\Contracts\UserDataEraser;

/** ADR-007 account deletion: removes every diary, water and settings row of the user. Idempotent. */
final class DiaryEraser implements UserDataEraser
{
    public function erase(string $userId): void
    {
        DiaryEntry::query()->where('user_id', $userId)->delete();
        WaterEntry::query()->where('user_id', $userId)->delete();
        DiarySetting::query()->whereKey($userId)->delete();
    }
}
