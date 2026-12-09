<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Nutrition\Enums\NutritionSource;
use App\Modules\Nutrition\Exceptions\ProductNotFoundException;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Services\SubmissionRecorder;
use App\Shared\Contracts\ProductNutritionLookup;
use App\Shared\Nutrition\Gtin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GET /app/products/barcode/{gtin} (decision N9): the local catalogue first, then the vendor
 * contract. Vendor values are stored as a pending `partner` submission, shown only once verified.
 */
final readonly class LookUpBarcode
{
    public function __construct(
        private ProductNutritionLookup $lookup,
        private SubmissionRecorder $recorder,
    ) {}

    public function execute(string $gtin): Product
    {
        if (! Gtin::isValid($gtin)) {
            throw ValidationException::withMessages(['gtin' => __('nutrition::validation.gtin')]);
        }

        $gtin = Gtin::normalize($gtin);
        $product = Product::withTrashed()->where('gtin', $gtin)->first();

        if ($product !== null) {
            return $product->trashed() || ! $product->is_active ? throw new ProductNotFoundException : $product;
        }

        $data = $this->lookup->find($gtin);

        if ($data === null) {
            throw new ProductNotFoundException;
        }

        return DB::transaction(function () use ($gtin, $data): Product {
            $product = Product::query()->create(['gtin' => $gtin, 'name' => $data->name, 'brand' => $data->brand, 'is_active' => true]);

            $this->recorder->submit($product, [
                'basis' => $data->basis,
                ...$data->nutrients,
                'allergens' => $data->allergens,
                'may_contain' => [],
                'source' => NutritionSource::Partner->value,
            ], null, 'lookup');

            return $product;
        });
    }
}
