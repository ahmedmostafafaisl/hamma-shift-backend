<?php

declare(strict_types=1);

namespace App\Modules\Geography\Actions;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Services\GeographyAudit;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** POST /admin/cities and PATCH /admin/cities/{id}. */
final readonly class SaveCity
{
    public function __construct(
        private GeographyAudit $audit,
        private GeographyCache $cache,
    ) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, ?City $city, array $attributes): City
    {
        $city ??= new City;

        DB::transaction(function () use ($actor, $city, $attributes): void {
            $event = $city->exists ? 'city.updated' : 'city.created';
            $city->fill($attributes)->save();
            $this->audit->record($actor, $city, $event, array_keys($attributes));
        });

        $this->cache->flush();

        return $city->refresh();
    }
}
