<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Nutrition\Enums\NutritionBasis;
use App\Modules\Nutrition\Models\NutritionSubmission;
use Illuminate\Validation\ValidationException;

/**
 * Values of the amount eaten (decision D3): a verified submission × servings, or × amount / 100
 * for per-100 g/ml values. Stored already multiplied so day totals are plain sums.
 */
final class EntryValues
{
    /**
     * @param  array{servings?: float|int|string|null, amount?: float|int|string|null}  $quantity
     * @return array<string, mixed> quantity columns and nutrient values
     *
     * @throws ValidationException when the quantity does not fit the values' basis
     */
    public static function fromSubmission(NutritionSubmission $submission, array $quantity): array
    {
        $perServing = $submission->basis === NutritionBasis::PerServing;
        $servings = $quantity['servings'] ?? null;
        $amount = $quantity['amount'] ?? null;

        if ($perServing && $servings === null) {
            throw ValidationException::withMessages(['servings' => __('validation.required', ['attribute' => 'servings'])]);
        }

        if (! $perServing && $amount === null) {
            throw ValidationException::withMessages(['amount' => __('validation.required', ['attribute' => 'amount'])]);
        }

        $factor = $perServing ? (float) $servings : (float) $amount / 100;
        $values = [
            'servings' => $perServing ? (float) $servings : null,
            'amount' => $perServing ? null : (float) $amount,
            'amount_unit' => $perServing ? null : ($submission->basis === NutritionBasis::Per100ml ? 'ml' : 'g'),
        ];

        foreach (DiaryEntry::NUTRIENTS as $field) {
            $value = $submission->getAttribute($field);
            $values[$field] = is_numeric($value) ? round((float) $value * $factor, 2) : null;
        }

        return $values;
    }

    /**
     * Manual entries: values typed are for one serving.
     *
     * @param  array<string, mixed>  $perServing
     * @return array<string, mixed>
     */
    public static function manual(array $perServing, float $servings): array
    {
        $values = ['servings' => $servings, 'amount' => null, 'amount_unit' => null];

        foreach (DiaryEntry::NUTRIENTS as $field) {
            $value = $perServing[$field] ?? null;
            $values[$field] = is_numeric($value) ? round((float) $value * $servings, 2) : null;
        }

        return $values;
    }

    /**
     * Per-serving values of an existing manual entry (to rescale it).
     *
     * @return array<string, float|null>
     */
    public static function perServingOf(DiaryEntry $entry): array
    {
        $servings = (float) ($entry->servings ?? 1) ?: 1.0;
        $values = [];

        foreach (DiaryEntry::NUTRIENTS as $field) {
            $value = $entry->getAttribute($field);
            $values[$field] = is_numeric($value) ? (float) $value / $servings : null;
        }

        return $values;
    }
}
