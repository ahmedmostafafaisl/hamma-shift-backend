<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Requests;

use App\Modules\HealthProfile\Enums\ActivityLevel;
use App\Modules\HealthProfile\Enums\Allergen;
use App\Modules\HealthProfile\Enums\Condition;
use App\Modules\HealthProfile\Enums\DietGoal;
use App\Modules\HealthProfile\Enums\Sex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Full profile (PUT). Metric units; ranges from docs/api/health-profile.md §5. */
final class UpdateHealthProfileRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $maxBirthYear = (int) now()->year - 5;

        return [
            'birth_year' => ['nullable', 'integer', 'between:1900,'.$maxBirthYear],
            'sex' => ['nullable', Rule::enum(Sex::class)],
            'weight_kg' => ['nullable', 'numeric', 'between:20,300', 'decimal:0,1'],
            'height_cm' => ['nullable', 'integer', 'between:100,250'],
            'conditions' => ['nullable', 'array:codes,other'],
            'conditions.codes' => ['sometimes', 'array', 'max:20'],
            'conditions.codes.*' => ['string', 'distinct', Rule::enum(Condition::class)],
            'conditions.other' => ['nullable', 'string', 'max:300'],
            'allergies' => ['nullable', 'array:codes,other'],
            'allergies.codes' => ['sometimes', 'array', 'max:20'],
            'allergies.codes.*' => ['string', 'distinct', Rule::enum(Allergen::class)],
            'allergies.other' => ['nullable', 'string', 'max:300'],
            'medications' => ['nullable', 'array', 'max:20'],
            'medications.*' => ['array:name,dose'],
            'medications.*.name' => ['required', 'string', 'max:100'],
            'medications.*.dose' => ['nullable', 'string', 'max:100'],
            'diet_goal' => ['nullable', Rule::enum(DietGoal::class)],
            'activity_level' => ['nullable', Rule::enum(ActivityLevel::class)],
        ];
    }
}
