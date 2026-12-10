<?php

declare(strict_types=1);

namespace App\Modules\Diary\Actions;

use App\Modules\Diary\Enums\EntryKind;
use App\Modules\Diary\Enums\Meal;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Services\BusinessDay;
use App\Modules\Diary\Services\EntryValues;
use App\Modules\Nutrition\Models\NutritionSubmission;
use Carbon\CarbonImmutable;

/**
 * PATCH /me/diary/entries/{id}. Values are recomputed from the SAME submission the entry was
 * logged with, never from newer values (decision in M5 §5).
 */
final class UpdateDiaryEntry
{
    /** @param  array<string, mixed>  $input  validated */
    public function execute(DiaryEntry $entry, array $input): DiaryEntry
    {
        if (isset($input['meal'])) {
            $entry->meal = Meal::from((string) $input['meal']);
        }

        if (isset($input['consumed_at'])) {
            $consumedAt = CarbonImmutable::parse((string) $input['consumed_at'])->utc();
            $entry->forceFill(['consumed_at' => $consumedAt, 'diary_date' => BusinessDay::of($consumedAt)]);
        }

        if ($entry->kind === EntryKind::Manual) {
            if (isset($input['name'])) {
                $entry->setTranslations('name', [app()->getLocale() => (string) $input['name']]);
            }

            $perServing = array_merge(EntryValues::perServingOf($entry), array_intersect_key($input, array_flip(DiaryEntry::NUTRIENTS)));
            $servings = (float) ($input['servings'] ?? $entry->servings ?? 1);
            $entry->forceFill(EntryValues::manual($perServing, $servings));
        } elseif (array_key_exists('servings', $input) || array_key_exists('amount', $input)) {
            $submission = NutritionSubmission::query()->findOrFail($entry->nutrition_submission_id);
            /** @var array{servings?: float|int|string|null, amount?: float|int|string|null} $quantity */
            $quantity = array_intersect_key($input, ['servings' => true, 'amount' => true]);
            $entry->forceFill(EntryValues::fromSubmission($submission, $quantity));
        }

        $entry->save();

        return $entry;
    }
}
