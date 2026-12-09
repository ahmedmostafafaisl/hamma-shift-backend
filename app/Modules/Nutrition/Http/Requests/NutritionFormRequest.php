<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Nutrition\Models\MenuItem;
use Illuminate\Foundation\Http\FormRequest;

/** Shared helpers for dashboard input (ADR-006: both languages required). */
abstract class NutritionFormRequest extends FormRequest
{
    /** Policy ability checked for this request: manage, import or verify. */
    protected string $ability = 'manage';

    public function authorize(): bool
    {
        return $this->user()?->can($this->ability, MenuItem::class) === true;
    }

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
