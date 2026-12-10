<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Services\NutritionAudit;
use App\Shared\Nutrition\Gtin;

/** Supermarket products (decision N9). The barcode is stored as GTIN-14. */
final readonly class ManageProducts
{
    public function __construct(private NutritionAudit $audit) {}

    /** @param  array<string, mixed>  $attributes */
    public function save(User $actor, ?Product $product, array $attributes): Product
    {
        if (is_string($attributes['gtin'] ?? null)) {
            $attributes['gtin'] = Gtin::normalize($attributes['gtin']);
        }

        $product ??= new Product;
        $event = $product->exists ? 'product.updated' : 'product.created';
        $product->fill($attributes)->save();
        $this->audit->record($actor, $product, $event, ['fields' => array_keys($attributes)]);

        return $product->refresh();
    }

    public function archive(User $actor, Product $product): void
    {
        $product->delete();
        $this->audit->record($actor, $product, 'product.archived');
    }
}
