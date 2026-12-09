<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Nutrition\Services\SubmissionValidator;

/** A new set of values for a menu item or product, with an optional evidence photo or PDF. */
final class SubmissionRequest extends NutritionFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return SubmissionValidator::rules() + [
            'evidence' => ['sometimes', 'file', 'mimes:jpeg,png,webp,pdf', 'max:10240'],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->modelAttributes();
        unset($data['evidence']);

        return $data;
    }
}
