<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;

/** Photo upload (multipart `file`) and gallery order (`ids`), decision O8. */
final class MediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Outlet::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.media.order')) {
            return [
                'ids' => ['required', 'array', 'max:'.Outlet::GALLERY_MAX],
                'ids.*' => ['integer', 'distinct'],
            ];
        }

        return ['file' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120']];
    }
}
