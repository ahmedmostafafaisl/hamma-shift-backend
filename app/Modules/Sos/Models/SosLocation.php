<?php

declare(strict_types=1);

namespace App\Modules\Sos\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

/**
 * Decision S4: the location trail of an active SOS.
 *
 * @property int $id
 * @property string $sos_id
 * @property Point $location
 * @property int|null $accuracy_m
 * @property CarbonImmutable $recorded_at
 */
final class SosLocation extends Model
{
    use HasSpatial;

    public const MAX_POINTS = 120;

    public const MIN_SECONDS_APART = 10;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['location' => Point::class, 'accuracy_m' => 'integer', 'recorded_at' => 'datetime'];
    }
}
