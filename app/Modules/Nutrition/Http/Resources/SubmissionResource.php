<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A submission as staff see it: values as entered (not rounded), source and review fields. @mixin NutritionSubmission */
final class SubmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var NutritionSubmission $submission */
        $submission = $this->resource;
        $number = fn (?string $v): ?float => $v === null ? null : (float) $v;
        $values = [];

        foreach (NutritionSubmission::NUTRIENTS as $field) {
            $values[$field] = $number($submission->getAttribute($field));
        }

        return [
            'id' => $submission->id,
            'subject' => $this->whenLoaded('subject', fn (): ?array => self::subject($submission->subject)),
            'subject_type' => $submission->subject_type,
            'subject_id' => $submission->subject_id,
            'status' => $submission->status->value,
            'basis' => $submission->basis->value,
            'serving_size' => $number($submission->serving_size),
            'serving_unit' => $submission->serving_unit?->value,
            'serving_label' => $submission->getTranslations('serving_label') ?: null,
            ...$values,
            'allergens' => $submission->allergens,
            'may_contain' => $submission->may_contain,
            'source' => $submission->source->value,
            'source_label' => $submission->source->label(),
            'evidence_note' => $submission->evidence_note,
            'has_evidence' => $submission->relationLoaded('media') ? $submission->getFirstMedia('evidence') !== null : null,
            'override_reason' => $submission->override_reason,
            'submitted_by' => $submission->submitted_by,
            'submitted_via' => $submission->submitted_via,
            'reviewed_by' => $submission->reviewed_by,
            'reviewed_at' => $submission->reviewed_at?->toIso8601ZuluString(),
            'rejection_reason' => $submission->rejection_reason,
            'created_at' => $submission->created_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function subject(mixed $subject): ?array
    {
        return match (true) {
            $subject instanceof MenuItem => [
                'type' => 'menu_item', 'id' => $subject->id, 'outlet_id' => $subject->outlet_id,
                'name' => $subject->getTranslations('name'), 'current_nutrition_id' => $subject->current_nutrition_id,
            ],
            $subject instanceof Product => [
                'type' => 'product', 'id' => $subject->id, 'gtin' => $subject->gtin,
                'name' => $subject->getTranslations('name'), 'current_nutrition_id' => $subject->current_nutrition_id,
            ],
            default => null,
        };
    }
}
