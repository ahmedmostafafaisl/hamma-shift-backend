<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Models\Zone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dashboard list filters for zones and points of interest. */
final class AdminListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Zone::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'city' => ['sometimes', 'string', 'max:60'],
            'type' => ['sometimes', 'string', 'max:20'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'trashed' => ['sometimes', Rule::in(['with', 'only'])],
            'per_page' => ['sometimes', 'integer', 'between:1,200'],
        ];
    }
}
