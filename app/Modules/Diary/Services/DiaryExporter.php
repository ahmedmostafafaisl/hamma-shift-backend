<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Diary\Models\WaterEntry;
use App\Shared\Contracts\UserDataExporter;

/** DL7: diary entries, water and diary settings. */
final class DiaryExporter implements UserDataExporter
{
    public function section(): string
    {
        return 'diary';
    }

    public function export(string $userId): array
    {
        $settings = DiarySetting::query()->find($userId);

        return [
            'entries' => DiaryEntry::query()->where('user_id', $userId)->orderBy('consumed_at')->get()->map(function (DiaryEntry $e): array {
                $row = [
                    'kind' => $e->kind->value,
                    'name' => $e->getTranslations('name'),
                    'meal' => $e->meal->value,
                    'consumed_at' => $e->consumed_at->toIso8601ZuluString(),
                    'date' => $e->diary_date->toDateString(),
                    'servings' => $e->servings,
                    'amount' => $e->amount,
                    'amount_unit' => $e->amount_unit,
                    'source' => $e->source,
                ];

                foreach (DiaryEntry::NUTRIENTS as $field) {
                    $row[$field] = $e->getAttribute($field);
                }

                return $row;
            })->all(),
            'water' => WaterEntry::query()->where('user_id', $userId)->orderBy('consumed_at')->get()
                ->map(fn (WaterEntry $w): array => ['amount_ml' => $w->amount_ml, 'consumed_at' => $w->consumed_at->toIso8601ZuluString()])->all(),
            'settings' => ['calorie_target' => $settings?->calorie_target, 'water_target_ml' => $settings?->water_target_ml],
        ];
    }
}
