<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Queries;

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Enums\OutletBadge;
use App\Modules\Outlets\Enums\OutletCategory;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OpeningHours;
use App\Modules\Outlets\Services\OutletSearch;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
use App\Shared\Pagination\KeysetCursor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Public directory reads (guests allowed): only published outlets and their active or
 * temporarily closed branches. docs/api/outlets.md §4.
 */
final readonly class DirectoryQuery
{
    public const CITY_SEARCH_LIMIT = 50;

    public function __construct(
        private OutletSearch $search,
        private OpeningHours $hours,
    ) {}

    /**
     * Map and "near me" list, nearest first, with a keyset cursor (ADR-005).
     *
     * @param  array{category: OutletCategory|null, healthy: bool, open_now: bool, outlet: string|null}  $filters
     * @return array{items: list<Branch>, next_cursor: string|null}
     */
    public function branchesNear(GeoPoint $point, int $radiusM, ?string $q, array $filters, ?string $cursor, int $perPage): array
    {
        $outletIds = $q !== null ? $this->search->ids($q) : null;

        if ($outletIds === []) {
            return ['items' => [], 'next_cursor' => null];
        }

        $query = Branch::query()
            ->select('branches.*')
            ->join('outlets', 'outlets.id', '=', 'branches.outlet_id')
            ->where('outlets.status', OutletStatus::Published->value)
            ->whereNull('outlets.deleted_at')
            ->whereIn('branches.status', BranchStatus::visible())
            ->when($filters['category'] !== null, fn ($b) => $b->where('outlets.category', $filters['category']?->value))
            ->when($filters['healthy'], fn ($b) => $b->whereExists(fn ($e) => $e->select(DB::raw(1))
                ->from('outlet_badges')
                ->whereColumn('outlet_badges.outlet_id', 'outlets.id')
                ->where('outlet_badges.badge', OutletBadge::HealthyChoice->value)))
            ->when($filters['outlet'] !== null, fn ($b) => $b->where('branches.outlet_id', $filters['outlet']))
            ->when($outletIds !== null, fn ($b) => $b->whereIn('branches.outlet_id', $outletIds));

        self::withDirectoryRelations($query);

        /** @var array{d: int|float|string, id: int|float|string}|null $after */
        $after = KeysetCursor::decode($cursor, ['d', 'id']);
        RadiusSearch::apply($query, 'location', $point, $radiusM, $after);

        $rows = $query->limit($perPage + 1)->get()->all();
        $page = array_slice($rows, 0, $perPage);
        $last = end($page);
        $next = count($rows) > $perPage && $last instanceof Branch
            ? KeysetCursor::encode(['d' => (int) ($last->getAttributes()['distance_m'] ?? 0), 'id' => $last->id])
            : null;

        // Applied after the distance step: a page may be shorter, the cursor stays correct (§4).
        if ($filters['open_now']) {
            $page = array_filter($page, fn (Branch $branch): bool => $this->hours->status($branch)['open_now']);
        }

        return ['items' => array_values($page), 'next_cursor' => $next];
    }

    /**
     * City browse for users without location: by name in the request language, or by search
     * relevance (first 50) when `q` is given.
     *
     * @param  array{category: OutletCategory|null, healthy: bool, open_now: bool, outlet: string|null}  $filters
     * @return array{items: list<Outlet>, next_cursor: string|null}
     */
    public function outletsInCity(string $cityId, ?string $q, array $filters, ?string $cursor, int $perPage): array
    {
        $sort = app()->getLocale() === 'en' ? 'name_en' : 'name_ar';
        $inCity = fn ($b) => $b->where('city_id', $cityId)->whereIn('status', BranchStatus::visible());

        $query = Outlet::query()
            ->where('status', OutletStatus::Published->value)
            ->whereHas('branches', $inCity)
            ->withCount(['branches as branches_in_city' => $inCity])
            ->with(['badges', 'media'])
            ->when($filters['category'] !== null, fn ($o) => $o->where('category', $filters['category']?->value))
            ->when($filters['healthy'], fn ($o) => $o->whereHas('badges', fn ($b) => $b->where('badge', OutletBadge::HealthyChoice->value)));

        if ($q !== null) {
            $ids = $this->search->ids($q, self::CITY_SEARCH_LIMIT);

            if ($ids === []) {
                return ['items' => [], 'next_cursor' => null];
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            /** @phpstan-ignore argument.type (placeholders only; IDs are bound) */
            $items = $query->whereIn('id', $ids)->orderByRaw("FIELD(id, {$placeholders})", $ids)->get()->all();

            return ['items' => array_values($items), 'next_cursor' => null];
        }

        $after = KeysetCursor::decode($cursor, ['n', 'id']);
        if ($after !== null) {
            $query->where(fn ($w) => $w->where($sort, '>', (string) $after['n'])
                ->orWhere(fn ($e) => $e->where($sort, (string) $after['n'])->where('id', '>', (string) $after['id'])));
        }

        $rows = $query->orderBy($sort)->orderBy('id')->limit($perPage + 1)->get()->all();
        $page = array_slice($rows, 0, $perPage);
        $last = end($page);

        return [
            'items' => array_values($page),
            'next_cursor' => count($rows) > $perPage && $last instanceof Outlet
                ? KeysetCursor::encode(['n' => (string) $last->getAttribute($sort), 'id' => $last->id])
                : null,
        ];
    }

    /** The outlet page: published outlet with its visible branches; 404 otherwise. */
    public function outlet(string $id): Outlet
    {
        $outlet = Outlet::query()
            ->whereKey($id)
            ->where('status', OutletStatus::Published->value)
            ->with(['badges', 'media', 'branches' => function ($b): void {
                $b->whereIn('status', BranchStatus::visible());
                self::withDirectoryRelations($b, outlet: false);
            }])
            ->first();

        return $outlet ?? throw (new ModelNotFoundException)->setModel(Outlet::class, [$id]);
    }

    public function branch(string $id): Branch
    {
        $query = Branch::query()
            ->whereKey($id)
            ->whereIn('status', BranchStatus::visible())
            ->whereHas('outlet', fn ($o) => $o->where('status', OutletStatus::Published->value));

        self::withDirectoryRelations($query);

        return $query->firstOrFail();
    }

    /**
     * Everything the branch resource and opening hours need, without N+1 queries.
     *
     * @param  Builder<Branch>|HasMany<Branch, Outlet>  $query
     */
    private static function withDirectoryRelations(mixed $query, bool $outlet = true): void
    {
        $today = CarbonImmutable::now(OpeningHours::TIMEZONE)->toDateString();
        $yesterday = CarbonImmutable::now(OpeningHours::TIMEZONE)->subDay()->toDateString();

        $relations = [
            'hours',
            'hourExceptions' => fn ($e) => $e->where('ends_on', '>=', $yesterday)->where('starts_on', '<=', $today),
        ];

        if ($outlet) {
            $relations[] = 'outlet.badges';
            $relations[] = 'outlet.media';
        }

        $query->with($relations);
    }
}
