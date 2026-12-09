<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Models;

use App\Modules\Outlets\Enums\OutletCategory;
use App\Modules\Outlets\Enums\OutletStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Attributes\SearchUsingFullText;
use Laravel\Scout\Searchable;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * A brand or business (decision O1). Its branches are the places on the map.
 *
 * @property string $id
 * @property OutletCategory $category
 * @property string|null $name_ar
 * @property string|null $name_en
 * @property string|null $search_ar
 * @property string|null $search_en
 * @property string|null $phone
 * @property string|null $website
 * @property OutletStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Outlet extends Model implements HasMedia
{
    use HasTranslations;
    use HasUlids;
    use InteractsWithMedia;
    use Searchable;
    use SoftDeletes;

    public const GALLERY_MAX = 10;

    public const COLLECTIONS = ['logo', 'cover', 'gallery'];

    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $guarded = ['id', 'name_ar', 'name_en', 'search_ar', 'search_en'];

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<OutletBadgeGrant, $this> */
    public function badges(): HasMany
    {
        return $this->hasMany(OutletBadgeGrant::class);
    }

    /**
     * ADR-002 V2: Scout's database engine searches the normalised columns with FULLTEXT.
     *
     * @return array<string, mixed>
     */
    #[SearchUsingFullText(['search_ar', 'search_en'])]
    public function toSearchableArray(): array
    {
        return ['search_ar' => $this->search_ar, 'search_en' => $this->search_en];
    }

    /**
     * Decision O8: originals on a private disk; only WebP conversions (no EXIF) are public.
     */
    public function registerMediaCollections(): void
    {
        $private = (string) config('filesystems.media_private_disk', 'media_originals');
        $public = (string) config('filesystems.media_public_disk', 'media');

        foreach (self::COLLECTIONS as $name) {
            $collection = $this->addMediaCollection($name)
                ->acceptsMimeTypes(self::MIME_TYPES)
                ->useDisk($private)
                ->storeConversionsOnDisk($public);

            if ($name !== 'gallery') {
                $collection->singleFile();
            }
        }
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (['thumb' => 200, 'card' => 640, 'large' => 1600] as $name => $size) {
            $this->addMediaConversion($name)
                ->performOnCollections(...self::COLLECTIONS)
                ->queued()
                ->format('webp')
                ->fit(Fit::Contain, $size, $size);
        }
    }

    protected function casts(): array
    {
        return [
            'category' => OutletCategory::class,
            'status' => OutletStatus::class,
            'published_at' => 'datetime',
        ];
    }
}
