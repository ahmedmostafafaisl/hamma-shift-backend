<?php

declare(strict_types=1);

namespace App\Modules\Diary\Actions;

use App\Modules\Diary\Models\WaterEntry;
use App\Modules\Diary\Services\BusinessDay;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;

/** Decision D7: water log. */
final class ManageWater
{
    public function log(User $user, int $amountMl, ?string $consumedAt): WaterEntry
    {
        $moment = $consumedAt !== null ? CarbonImmutable::parse($consumedAt)->utc() : CarbonImmutable::now();

        return WaterEntry::query()->create([
            'user_id' => $user->id,
            'amount_ml' => $amountMl,
            'consumed_at' => $moment,
            'diary_date' => BusinessDay::of($moment),
        ]);
    }

    public function delete(WaterEntry $entry): void
    {
        $entry->delete();
    }
}
