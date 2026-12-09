<?php

declare(strict_types=1);

namespace App\Modules\Geography\Actions;

use App\Modules\Geography\Models\Zone;
use App\Modules\Geography\Services\GeographyAudit;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** POST /admin/zones and PATCH /admin/zones/{id}; the area in m² is recomputed by MySQL. */
final readonly class SaveZone
{
    public function __construct(
        private GeographyAudit $audit,
        private GeographyCache $cache,
    ) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, ?Zone $zone, array $attributes): Zone
    {
        $zone ??= new Zone;

        DB::transaction(function () use ($actor, $zone, $attributes): void {
            $event = $zone->exists ? 'zone.updated' : 'zone.created';
            $zone->fill($attributes)->save();

            if (array_key_exists('area', $attributes)) {
                DB::update('UPDATE zones SET area_m2 = ROUND(ST_Area(area)) WHERE id = ?', [$zone->id]);
            }

            $this->audit->record($actor, $zone, $event, array_keys($attributes));
        });

        $this->cache->flush();

        return $zone->refresh();
    }
}
