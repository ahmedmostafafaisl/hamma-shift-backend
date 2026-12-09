<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

/** Decision N10: one `.xlsx` or UTF-8 `.csv` file, up to 10 MB. */
final class ImportRequest extends NutritionFormRequest
{
    protected string $ability = 'import';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }

        return [
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:10240'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
