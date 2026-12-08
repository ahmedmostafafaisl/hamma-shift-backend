<?php

declare(strict_types=1);

namespace Tests\Support\Models;

use Illuminate\Database\Eloquent\Model;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

/**
 * Test-only model for the spatial smoke test (ADR-002 risk: axis order through
 * laravel-eloquent-spatial). The table is created and dropped by the test itself.
 *
 * @property int $id
 * @property Point $location
 */
final class SpatialProbe extends Model
{
    use HasSpatial;

    public $timestamps = false;

    protected $table = 'smoke_spatial_probe';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['location' => Point::class];
    }
}
