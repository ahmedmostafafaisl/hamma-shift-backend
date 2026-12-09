<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Nutrition\Enums\NutritionSource;
use Illuminate\Validation\Rule;

/** Dashboard tables: `q`, `filter[...]`, `per_page` ≤ 100 (ADR-005 page pagination). */
final class AdminListRequest extends NutritionFormRequest
{
    public function authorize(): bool
    {
        $this->ability = $this->routeIs('*.nutrition.queue') ? 'verify' : 'manage';

        return parent::authorize();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filter' => ['sometimes', 'array'],
            'filter.trashed' => ['sometimes', Rule::in(['with'])],
            'filter.outlet' => ['sometimes', 'string', 'size:26'],
            'filter.source' => ['sometimes', Rule::enum(NutritionSource::class)],
            'filter.submitted_via' => ['sometimes', Rule::in(['dashboard', 'import', 'lookup'])],
        ];
    }

    public function perPage(): int
    {
        return $this->integer('per_page', 25);
    }

    /** @return array{outlet?: string, source?: string, submitted_via?: string} */
    public function queueFilters(): array
    {
        /** @var array{outlet?: string, source?: string, submitted_via?: string} $filters */
        $filters = array_intersect_key((array) $this->validated('filter', []), array_flip(['outlet', 'source', 'submitted_via']));

        return $filters;
    }
}
