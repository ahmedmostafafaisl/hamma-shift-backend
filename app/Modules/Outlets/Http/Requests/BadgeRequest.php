<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;

final class BadgeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('badge', Outlet::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['sometimes', 'nullable', 'string', 'max:500']];
    }
}
