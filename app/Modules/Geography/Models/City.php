<?php

declare(strict_types=1);

namespace App\Modules\Geography\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Objects\Polygon;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;
use Spatie\Translatable\HasTranslations;

/**
 * @property string $id
 * @property string $slug
 * @property string $country_code
 * @property Point $center
 * @property Polygon|null $boundary
 * @property string $timezone
 * @property bool $is_active
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class City extends Model
{
    use HasSpatial;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = ['id'];

    /** @return HasMany<Zone, $this> */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    /** @return HasMany<PointOfInterest, $this> */
    public function pointsOfInterest(): HasMany
    {
        return $this->hasMany(PointOfInterest::class);
    }

    protected function casts(): array
    {
        return [
            'center' => Point::class,
            'boundary' => Polygon::class,
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }
}
