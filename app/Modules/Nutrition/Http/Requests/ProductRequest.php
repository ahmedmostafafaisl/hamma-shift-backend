<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Nutrition\Models\Product;
use App\Shared\Nutrition\Gtin;
use Closure;

final class ProductRequest extends NutritionFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $productId = $this->route('id');

        return [
            'gtin' => [$this->creating() ? 'required' : 'sometimes', 'string', function (string $attribute, mixed $value, Closure $fail) use ($productId): void {
                if (! is_string($value) || ! Gtin::isValid($value)) {
                    $fail(__('nutrition::validation.gtin'));

                    return;
                }

                $taken = Product::withTrashed()->where('gtin', Gtin::normalize($value))
                    ->when(is_string($productId), fn ($q) => $q->whereKeyNot($productId))
                    ->exists();

                if ($taken) {
                    $fail(__('validation.unique', ['attribute' => $attribute]));
                }
            }],
            'is_active' => ['sometimes', 'boolean'],
        ] + $this->translatable('name', true, 150) + $this->translatable('brand', false, 100);
    }
}
