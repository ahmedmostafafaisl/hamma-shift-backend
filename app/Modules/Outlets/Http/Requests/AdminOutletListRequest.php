<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Enums\OutletCategory;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dashboard outlet table (ADR-005 page pagination). */
final class AdminOutletListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Outlet::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(OutletStatus::class)],
            'category' => ['sometimes', Rule::enum(OutletCategory::class)],
            'city' => ['sometimes', 'string', 'size:26'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'trashed' => ['sometimes', Rule::in(['with', 'only'])],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
