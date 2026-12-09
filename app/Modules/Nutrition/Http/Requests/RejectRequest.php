<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

final class RejectRequest extends NutritionFormRequest
{
    protected string $ability = 'verify';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }
}
