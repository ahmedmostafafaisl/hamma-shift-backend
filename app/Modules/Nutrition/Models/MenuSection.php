<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property string $id
 * @property string $outlet_id
 * @property int $position
 */
final class MenuSection extends Model
{
    use HasTranslations;
    use HasUlids;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = ['id'];

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'section_id');
    }

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
