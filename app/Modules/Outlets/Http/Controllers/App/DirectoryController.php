<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Controllers\App;

use App\Modules\Outlets\Http\Requests\AppListRequest;
use App\Modules\Outlets\Http\Resources\BranchResource;
use App\Modules\Outlets\Http\Resources\OutletResource;
use App\Modules\Outlets\Http\Resources\OutletSummaryResource;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Queries\DirectoryQuery;
use App\Shared\Contracts\CityLocator;
use App\Shared\Geo\GeoPoint;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public outlet directory (guests allowed), docs/api/outlets.md §4. */
final class DirectoryController
{
    public function branches(AppListRequest $request, DirectoryQuery $query): JsonResponse
    {
        $perPage = KeysetCursor::perPage($request->input('per_page'));
        /** @var GeoPoint $point */
        $point = $request->point();

        $page = $query->branchesNear(
            $point,
            $request->integer('radius', 2000),
            $request->searchText(),
            $request->filters(),
            $request->filled('cursor') ? (string) $request->string('cursor') : null,
            $perPage,
        );

        return KeysetCursor::response(BranchResource::collection($page['items'])->resolve($request), $page['next_cursor'], $perPage);
    }

    public function cityOutlets(AppListRequest $request, string $city, DirectoryQuery $query, CityLocator $cities): JsonResponse
    {
        $cityId = $cities->activeCityId($city);
        abort_if($cityId === null, 404);

        $perPage = KeysetCursor::perPage($request->input('per_page'));
        $page = $query->outletsInCity(
            $cityId,
            $request->searchText(),
            $request->filters(),
            $request->filled('cursor') ? (string) $request->string('cursor') : null,
            $perPage,
        );

        return KeysetCursor::response(OutletSummaryResource::collection($page['items'])->resolve($request), $page['next_cursor'], $perPage);
    }

    public function outlet(AppListRequest $request, string $id, DirectoryQuery $query): OutletResource
    {
        $outlet = $query->outlet($id);
        $point = $request->point();

        if ($point !== null) {
            $sorted = $outlet->branches->each(function (Branch $branch) use ($point): void {
                $branch->setAttribute('distance_m', (int) round(self::metres($point, GeoPoint::fromPoint($branch->location))));
            })->sortBy(fn (Branch $branch): int => (int) $branch->getAttributes()['distance_m'])->values();

            $outlet->setRelation('branches', $sorted);
        }

        return new OutletResource($outlet);
    }

    public function branch(Request $request, string $id, DirectoryQuery $query): BranchResource
    {
        return new BranchResource($query->branch($id));
    }

    /** Great-circle distance for the few branches of one outlet (MySQL does it for lists). */
    private static function metres(GeoPoint $a, GeoPoint $b): float
    {
        $rad = M_PI / 180;
        $h = sin(($b->latitude - $a->latitude) * $rad / 2) ** 2
            + cos($a->latitude * $rad) * cos($b->latitude * $rad) * sin(($b->longitude - $a->longitude) * $rad / 2) ** 2;

        return 2 * 6_371_008.8 * asin(min(1, sqrt($h)));
    }
}
