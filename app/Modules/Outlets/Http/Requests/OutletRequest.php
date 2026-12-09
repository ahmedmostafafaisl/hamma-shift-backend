<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Enums\OutletCategory;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Validation\Rule;

final class OutletRequest extends AdminOutletRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? 'create' : 'update', Outlet::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => [$this->creating() ? 'required' : 'sometimes', Rule::enum(OutletCategory::class)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
            'website' => ['sometimes', 'nullable', 'url:https,http', 'max:255'],
        ] + $this->translatable('name', true, 150) + $this->translatable('description', false, 2000);
    }
}
