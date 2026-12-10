<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Enums\NutritionBasis;
use App\Modules\Nutrition\Enums\NutritionSource;
use App\Modules\Nutrition\Enums\ServingUnit;
use App\Shared\Nutrition\Allergen;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One rule set for nutrition values, used by the dashboard and by every import row, followed by
 * the decision N8 sanity checks.
 */
final readonly class SubmissionValidator
{
    public function __construct(private NutritionRules $rules) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $rules = [
            'basis' => ['required', Rule::enum(NutritionBasis::class)],
            'serving_size' => ['nullable', 'required_if:basis,per_serving', 'numeric', 'gt:0', 'max:5000'],
            'serving_unit' => ['nullable', 'required_with:serving_size', Rule::enum(ServingUnit::class)],
            'serving_label' => ['nullable', 'array:ar,en'],
            'serving_label.ar' => ['required_with:serving_label', 'string', 'max:100'],
            'serving_label.en' => ['required_with:serving_label', 'string', 'max:100'],
            'allergens' => ['present', 'array'],
            'allergens.*' => ['string', 'distinct', Rule::in(Allergen::codes())],
            'may_contain' => ['sometimes', 'array'],
            'may_contain.*' => ['string', 'distinct', Rule::in(Allergen::codes())],
            'source' => ['required', Rule::enum(NutritionSource::class)],
            'evidence_note' => ['nullable', 'string', 'max:500'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];

        foreach (NutritionRules::MAXIMA as $field => $max) {
            $rules[$field] = [$field === 'energy_kcal' ? 'required' : 'nullable', 'numeric', 'min:0', 'max:'.$max];
        }

        return $rules;
    }

    /**
     * Sanity checks; skipped when an override reason is given (reviewers see it).
     *
     * @param  array<string, mixed>  $values  already passed rules()
     *
     * @throws ValidationException
     */
    public function assertSane(array $values): void
    {
        if (is_string($values['override_reason'] ?? null) && trim($values['override_reason']) !== '') {
            return;
        }

        $problems = $this->rules->problems($values);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * Full validation of raw input (import rows).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        /** @var array<string, mixed> $values */
        $values = Validator::make($input, self::rules())->validate();
        $this->assertSane($values);

        return $values;
    }
}
