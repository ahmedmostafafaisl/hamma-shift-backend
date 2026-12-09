<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use BackedEnum;
use Illuminate\Http\UploadedFile;

/**
 * Records a new set of values as a `pending` submission (decision N2). Values identical to the
 * current verified ones, or to the latest pending ones, create nothing (so re-imports are no-ops).
 */
final readonly class SubmissionRecorder
{
    public function __construct(private NutritionAudit $audit) {}

    /** @param  array<string, mixed>  $values  validated submission fields */
    public function submit(MenuItem|Product $subject, array $values, ?User $actor, string $channel, ?UploadedFile $evidence = null): ?NutritionSubmission
    {
        foreach (['allergens', 'may_contain'] as $list) {
            $values[$list] = is_array($values[$list] ?? null) ? array_values(array_unique($values[$list])) : [];
        }

        foreach ($this->comparable($subject) as $existing) {
            if ($this->sameValues($existing, $values)) {
                return null;
            }
        }

        $submission = new NutritionSubmission(array_intersect_key($values, array_flip([
            ...NutritionSubmission::VALUE_FIELDS, 'evidence_note', 'override_reason',
        ])));
        $submission->subject()->associate($subject);
        $submission->forceFill([
            'status' => SubmissionStatus::Pending,
            'submitted_by' => $actor?->id,
            'submitted_via' => $channel,
        ])->save();

        if ($evidence !== null) {
            $submission->addMedia($evidence)->usingFileName(bin2hex(random_bytes(16)).'.'.($evidence->getClientOriginalExtension() ?: 'bin'))->toMediaCollection('evidence');
        }

        $this->audit->record($actor, $submission, 'nutrition.submitted', ['subject_id' => $subject->getKey(), 'via' => $channel]);

        return $submission;
    }

    /** @return list<NutritionSubmission> the current verified submission and the latest pending one */
    private function comparable(MenuItem|Product $subject): array
    {
        $current = $subject->currentNutrition()->first();
        $pending = $subject->nutritionSubmissions()->where('status', SubmissionStatus::Pending->value)->latest('id')->first();

        return array_values(array_filter([$current, $pending]));
    }

    /** @param  array<string, mixed>  $values */
    private function sameValues(NutritionSubmission $existing, array $values): bool
    {
        foreach (NutritionSubmission::VALUE_FIELDS as $field) {
            $old = $field === 'serving_label' ? ($existing->getTranslations('serving_label') ?: null) : $existing->getAttribute($field);
            $new = $values[$field] ?? null;

            $old = $old instanceof BackedEnum ? $old->value : $old;
            $new = $new instanceof BackedEnum ? $new->value : $new;

            if (in_array($field, NutritionSubmission::NUTRIENTS, true) || $field === 'serving_size') {
                if (($old === null) !== ($new === null) || ($old !== null && abs((float) $old - (float) $new) > 0.004)) {
                    return false;
                }

                continue;
            }

            if (is_array($old) && is_array($new)) {
                sort($old);
                sort($new);
            }

            if ($old != $new) {
                return false;
            }
        }

        return true;
    }
}
