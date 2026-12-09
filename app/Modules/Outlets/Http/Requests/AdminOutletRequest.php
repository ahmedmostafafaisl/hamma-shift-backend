<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shared helpers for dashboard outlet input (ADR-006: both languages required). */
abstract class AdminOutletRequest extends FormRequest
{
    protected function creating(): bool
    {
        return $this->isMethod('POST');
    }

    /** @return array<string, mixed> */
    protected function translatable(string $field, bool $required, int $max): array
    {
        $rule = $required
            ? [$this->creating() ? 'required' : 'sometimes', 'array:ar,en']
            : ['sometimes', 'nullable', 'array:ar,en'];

        return [
            $field => $rule,
            "{$field}.ar" => ["required_with:{$field}", 'string', "max:{$max}"],
            "{$field}.en" => ["required_with:{$field}", 'string', "max:{$max}"],
        ];
    }

    /** @return array<string, mixed> */
    public function modelAttributes(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return $data;
    }
}
