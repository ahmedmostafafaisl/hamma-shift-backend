<?php

declare(strict_types=1);

namespace App\Modules\Geography\Queries;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
use App\Shared\Pagination\KeysetCursor;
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

    /**
     * Cursor list (ADR-005): nearest first when a position is given, otherwise by ID.
     *
     * @return array{items: list<PointOfInterest>, next_cursor: string|null}
     */
    public function pointsOfInterest(City $city, ?PointOfInterestType $type, ?GeoPoint $near, int $radiusM, ?string $cursor, int $perPage): array
    {
        $query = PointOfInterest::query()
            ->where('city_id', $city->id)
            ->where('is_active', true)
            ->when($type !== null, fn ($q) => $q->where('type', $type));

        if ($near !== null) {
            /** @var array{d: int|float|string, id: int|float|string}|null $after */
            $after = KeysetCursor::decode($cursor, ['d', 'id']);
            RadiusSearch::apply($query, 'location', $near, $radiusM, $after);
        } else {
            $after = KeysetCursor::decode($cursor, ['id']);
            $query->when($after !== null, fn ($q) => $q->where('id', '>', (string) ($after['id'] ?? '')))->orderBy('id');
        }

        $rows = $query->limit($perPage + 1)->get()->all();
        $items = array_slice($rows, 0, $perPage);
        $last = end($items);

        $next = count($rows) > $perPage && $last instanceof PointOfInterest
            ? KeysetCursor::encode($near !== null
                ? ['d' => (int) ($last->getAttributes()['distance_m'] ?? 0), 'id' => $last->id]
                : ['id' => $last->id])
            : null;

        return ['items' => array_values($items), 'next_cursor' => $next];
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
