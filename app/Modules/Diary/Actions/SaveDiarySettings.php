<?php

declare(strict_types=1);

namespace App\Modules\Diary\Actions;

use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Identity\Models\User;

/** PUT /me/diary/settings: null means automatic. */
final class SaveDiarySettings
{
    public function execute(User $user, ?int $calorieTarget, ?int $waterTargetMl): DiarySetting
    {
        return DiarySetting::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['calorie_target' => $calorieTarget, 'water_target_ml' => $waterTargetMl],
        );
    }
}
