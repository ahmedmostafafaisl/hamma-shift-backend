<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Models;

use App\Modules\Outlets\Enums\BranchStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;
use Spatie\Translatable\HasTranslations;

/**
 * One place of an outlet: a map point, an address and opening hours.
 *
 * @property string $id
 * @property string $outlet_id
 * @property string $city_id
 * @property Point $location
 * @property string|null $phone
 * @property bool $is_open_24h
 * @property BranchStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Branch extends Model
{
    use HasSpatial;
    use HasTranslations;
    use HasUlids;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'address'];

    protected $guarded = ['id'];

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<BranchHour, $this> */
    public function hours(): HasMany
    {
        return $this->hasMany(BranchHour::class)->orderBy('day_of_week')->orderBy('opens_at');
    }

    /** @return HasMany<BranchHourException, $this> */
    public function hourExceptions(): HasMany
    {
        return $this->hasMany(BranchHourException::class)->orderBy('starts_on');
    }

    protected function casts(): array
    {
        return [
            'location' => Point::class,
            'is_open_24h' => 'boolean',
            'status' => BranchStatus::class,
        ];
    }
}
