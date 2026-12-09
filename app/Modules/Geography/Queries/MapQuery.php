<?php

declare(strict_types=1);

namespace App\Modules\Geography\Queries;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/** Public reads (guests allowed): only active, non-deleted records of active cities. */
final class MapQuery
{
    /** @return Collection<int, City> */
    public function cities(): Collection
    {
        return City::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get();
    }

    /** By ULID or slug; 404 when missing or inactive. */
    public function city(string $idOrSlug): City
    {
        return City::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereKey($idOrSlug)->orWhere('slug', $idOrSlug))
            ->firstOrFail();
    }

    /** @return Collection<int, Zone> */
    public function zones(City $city): Collection
    {
        return Zone::query()
            ->where('city_id', $city->id)
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /** @return LengthAwarePaginator<int, PointOfInterest> */
    public function pointsOfInterest(City $city, ?PointOfInterestType $type, ?GeoPoint $near, int $radiusM, int $perPage): LengthAwarePaginator
    {
        $query = PointOfInterest::query()
            ->where('city_id', $city->id)
            ->where('is_active', true)
            ->when($type !== null, fn ($q) => $q->where('type', $type));

        $near !== null
            ? RadiusSearch::apply($query, 'location', $near, $radiusM)
            : $query->orderBy('id');

        return $query->paginate($perPage)->withQueryString();
    }

    public function pointOfInterest(string $id): PointOfInterest
    {
        return PointOfInterest::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->whereHas('city', fn ($q) => $q->where('is_active', true))
            ->firstOrFail();
    }
}
