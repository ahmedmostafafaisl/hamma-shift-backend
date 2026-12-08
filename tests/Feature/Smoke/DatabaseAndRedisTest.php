<?php

declare(strict_types=1);

namespace Tests\Feature\Smoke;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

/*
 * Runtime checks of the infrastructure ADR-002 depends on.
 * No RefreshDatabase here: the spatial test runs DDL, which MySQL commits implicitly.
 */

it('runs on MySQL 8.4', function () {
    expect(DB::selectOne('SELECT VERSION() AS v')->v)->toStartWith('8.4');
});

it('indexes 2-letter words in FULLTEXT (search variant V2 requirement)', function () {
    expect((int) DB::selectOne('SELECT @@innodb_ft_min_token_size AS v')->v)->toBe(2);
});

it('uses utf8mb4_0900_ai_ci on the connection', function () {
    expect(config('database.connections.mysql.collation'))->toBe('utf8mb4_0900_ai_ci')
        ->and(DB::selectOne('SELECT @@collation_connection AS v')->v)->toBe('utf8mb4_0900_ai_ci');
});

it('reaches Redis', function () {
    expect(Redis::connection()->ping())->toBeTruthy();
});

/**
 * Risk "spatial package axis order" (ADR-002): the prototype used raw SQL only.
 * This proves laravel-eloquent-spatial stores latitude and longitude the right way round.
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

it('stores SRID 4326 points with the correct axis order through the spatial package', function () {
    Schema::dropIfExists('smoke_spatial_probe');
    Schema::create('smoke_spatial_probe', function (Blueprint $table) {
        $table->id();
        $table->geography('location', subtype: 'point', srid: 4326);
    });

    try {
        $lat = 24.4672;   // Prophet's Mosque (approx.)
        $lng = 39.6111;

        $probe = SpatialProbe::create(['location' => new Point($lat, $lng, 4326)]);

        $raw = DB::selectOne(
            'SELECT ST_Latitude(location) AS lat, ST_Longitude(location) AS lng, ST_SRID(location) AS srid FROM smoke_spatial_probe WHERE id = ?',
            [$probe->id],
        );

        expect((float) $raw->lat)->toEqualWithDelta($lat, 1e-7)
            ->and((float) $raw->lng)->toEqualWithDelta($lng, 1e-7)
            ->and((int) $raw->srid)->toBe(4326);

        $reloaded = SpatialProbe::findOrFail($probe->id);
        expect($reloaded->location->latitude)->toEqualWithDelta($lat, 1e-7)
            ->and($reloaded->location->longitude)->toEqualWithDelta($lng, 1e-7);
    } finally {
        Schema::dropIfExists('smoke_spatial_probe');
    }
});
