<?php

declare(strict_types=1);

namespace App\Modules\Geography\Models;

use App\Modules\Geography\Enums\PointOfInterestType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;
use Spatie\Translatable\HasTranslations;

/**
 * @property string $id
 * @property string $city_id
 * @property PointOfInterestType $type
 * @property Point $location
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property float|null $distance_m
 */
final class PointOfInterest extends Model
{
    use HasSpatial;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $table = 'points_of_interest';

    protected $guarded = ['id'];

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    protected function casts(): array
    {
        return [
            'type' => PointOfInterestType::class,
            'location' => Point::class,
            'is_active' => 'boolean',
        ];
    }
}
