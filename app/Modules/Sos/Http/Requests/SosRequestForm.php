<?php

declare(strict_types=1);

namespace App\Modules\Sos\Http\Requests;

use App\Modules\Sos\Enums\SosKind;
use App\Modules\Sos\Enums\SosStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of every SOS endpoint (docs/api/sos.md §3, §4), chosen by route name. */
final class SosRequestForm extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $point = [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
        ];

        return match (true) {
            $this->routeIs('*sos.store') => $point + [
                'kind' => ['sometimes', 'nullable', Rule::enum(SosKind::class)],
                'note' => ['sometimes', 'nullable', 'string', 'max:280'],
            ],
            $this->routeIs('*sos.locations') => $point,
            $this->routeIs('*sos.notes') => ['body' => ['required', 'string', 'max:1000']],
            $this->routeIs('*sos.close') => [
                'outcome' => ['required', Rule::in(SosStatus::outcomes())],
                'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ],
            $this->routeIs('*sos.queue') => [
                'filter' => ['sometimes', 'array'],
                'filter.status' => ['sometimes', Rule::in(['active', 'closed'])],
                'filter.since' => ['sometimes', 'date'],
                'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            ],
            default => [
                'cursor' => ['sometimes', 'nullable', 'string', 'max:200'],
                'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            ],
        };
    }
}
