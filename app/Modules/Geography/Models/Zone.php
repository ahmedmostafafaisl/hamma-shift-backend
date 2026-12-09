<?php

declare(strict_types=1);

namespace App\Modules\Geography\Models;

use App\Modules\Geography\Enums\ZoneType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;
use Spatie\Translatable\HasTranslations;

/**
 * A named area of a city; with is_geofence it is also a geofence (decision G3).
 *
 * @property string $id
 * @property string $city_id
 * @property ZoneType $type
 * @property MultiPolygon $area
 * @property int $area_m2
 * @property string $color
 * @property bool $is_geofence
 * @property bool $is_active
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Zone extends Model
{
    use HasSpatial;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $guarded = ['id'];

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    protected function casts(): array
    {
        return [
            'type' => ZoneType::class,
            'area' => MultiPolygon::class,
            'area_m2' => 'integer',
            'is_geofence' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }
}
