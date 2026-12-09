<?php

declare(strict_types=1);

namespace App\Modules\Geography\Queries;

use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Dashboard lists: every record, filters by city, type, name, and deleted state. */
final class AdminGeographyQuery
{
    /**
     * @param  array{city?: string, type?: string, search?: string|null, trashed?: string, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, Zone>
     */
    public function zones(array $filters): LengthAwarePaginator
    {
        /** @var Builder<Zone> $query */
        $query = self::filter(Zone::query(), $filters)->orderBy('city_id')->orderBy('position')->orderBy('id');

        return $query->paginate($filters['per_page'] ?? 50)->withQueryString();
    }

    /**
     * @param  array{city?: string, type?: string, search?: string|null, trashed?: string, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, PointOfInterest>
     */
    public function pointsOfInterest(array $filters): LengthAwarePaginator
    {
        /** @var Builder<PointOfInterest> $query */
        $query = self::filter(PointOfInterest::query(), $filters)->orderBy('city_id')->orderBy('id');

        return $query->paginate($filters['per_page'] ?? 50)->withQueryString();
    }

    /**
     * @template TModel of Zone|PointOfInterest
     *
     * @param  Builder<TModel>  $query
     * @param  array{city?: string, type?: string, search?: string|null, trashed?: string, per_page?: int}  $filters
     * @return Builder<TModel>
     */
    private static function filter(Builder $query, array $filters): Builder
    {
        $search = $filters['search'] ?? null;
        $city = $filters['city'] ?? null;
        $type = $filters['type'] ?? null;

        return $query
            ->when(($filters['trashed'] ?? null) === 'with', fn ($q) => $q->withTrashed())
            ->when(($filters['trashed'] ?? null) === 'only', fn ($q) => $q->onlyTrashed())
            ->when($city !== null, fn ($q) => $q->where('city_id', $city))
            ->when($type !== null, fn ($q) => $q->where('type', $type))
            ->when(is_string($search) && $search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes((string) $search, '\\%_').'%';
                $q->where(fn ($w) => $w->where('name->ar', 'like', $like)->orWhere('name->en', 'like', $like));
            });
    }
}
