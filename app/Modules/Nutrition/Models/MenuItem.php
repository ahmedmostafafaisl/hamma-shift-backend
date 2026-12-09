<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use App\Modules\Outlets\Models\Outlet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * A dish or drink of an outlet (one serving, decision N3).
 *
 * @property string $id
 * @property string $outlet_id
 * @property string|null $section_id
 * @property string|null $external_ref
 * @property bool $is_available
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class MenuItem extends Model implements HasMedia
{
    use HasNutrition;
    use HasTranslations;
    use HasUlids;
    use InteractsWithMedia;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $guarded = ['id', 'name_ar', 'name_en', 'search_ar', 'search_en', 'current_nutrition_id'];

    /**
     * Reading the outlet through a relationship is allowed across modules (ADR-001).
     *
     * @return BelongsTo<Outlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<MenuSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(MenuSection::class);
    }

    /** Same photo rules as outlets (decision O8): private original, public WebP conversions. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->useDisk((string) config('filesystems.media_private_disk', 'media_originals'))
            ->storeConversionsOnDisk((string) config('filesystems.media_public_disk', 'media'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (['thumb' => 200, 'card' => 640, 'large' => 1600] as $name => $size) {
            $this->addMediaConversion($name)
                ->performOnCollections('photo')
                ->queued()
                ->format('webp')
                ->fit(Fit::Contain, $size, $size);
        }
    }

    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'position' => 'integer',
        ];
    }
}
