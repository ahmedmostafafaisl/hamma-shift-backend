<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

use App\Shared\Nutrition\Allergen;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /app/outlets/{id}/menu filters. `exclude_allergens` comes from the user's profile on the
 * device; the server never reads health data for this (ADR-007).
 */
final class MenuRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            'filter.max_kcal' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'filter.verified_only' => ['sometimes', 'boolean'],
            'filter.exclude_allergens' => ['sometimes', 'string', 'max:300', function (string $attribute, mixed $value, Closure $fail): void {
                if (array_diff(self::codes($value), Allergen::codes()) !== []) {
                    $fail(__('validation.in', ['attribute' => $attribute]));
                }
            }],
        ];
    }

    /** @return array{max_kcal: int|null, exclude_allergens: list<string>, verified_only: bool} */
    public function filters(): array
    {
        $filter = (array) $this->validated('filter', []);

        return [
            'max_kcal' => isset($filter['max_kcal']) ? (int) $filter['max_kcal'] : null,
            'exclude_allergens' => self::codes($filter['exclude_allergens'] ?? null),
            'verified_only' => filter_var($filter['verified_only'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /** @return list<string> */
    private static function codes(mixed $value): array
    {
        return is_string($value) ? array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $c): bool => $c !== '')) : [];
    }
}
