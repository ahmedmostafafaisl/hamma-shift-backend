<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A supermarket product found by its barcode (decision N9).
 *
 * @property string $id
 * @property string $gtin GTIN-14
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Product extends Model
{
    use HasNutrition;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'brand'];

    protected $guarded = ['id', 'current_nutrition_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
