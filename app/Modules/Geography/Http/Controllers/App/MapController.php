<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Controllers\App;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Modules\Geography\Http\Requests\NearbyRequest;
use App\Modules\Geography\Http\Resources\CityResource;
use App\Modules\Geography\Http\Resources\PointOfInterestResource;
use App\Modules\Geography\Http\Resources\ZoneResource;
use App\Modules\Geography\Queries\MapQuery;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Geography\Services\GeographyLocator;
use App\Shared\Geo\GeoPoint;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public map endpoints (guests allowed), docs/api/geography.md §3. */
final class MapController
{
    public function cities(Request $request, MapQuery $query, GeographyCache $cache): JsonResponse
    {
        $data = $cache->remember('cities', fn (): array => CityResource::collection($query->cities())->resolve($request));

        return response()->json(['data' => $data]);
    }

    public function zones(Request $request, string $city, MapQuery $query, GeographyCache $cache): JsonResponse
    {
        $model = $query->city($city);
        $data = $cache->remember("zones:{$model->id}", fn (): array => ZoneResource::collection($query->zones($model))->resolve($request));

        return response()->json(['data' => $data]);
    }

    public function pointsOfInterest(NearbyRequest $request, string $city, MapQuery $query): JsonResponse
    {
        $type = $request->input('filter.type');
        $perPage = KeysetCursor::perPage($request->input('per_page'));
        $page = $query->pointsOfInterest(
            $query->city($city),
            is_string($type) ? PointOfInterestType::from($type) : null,
            $request->point(),
            $request->integer('radius', 1000),
            $request->filled('cursor') ? (string) $request->string('cursor') : null,
            $perPage,
        );

        return KeysetCursor::response(PointOfInterestResource::collection($page['items'])->resolve($request), $page['next_cursor'], $perPage);
    }

    public function pointOfInterest(string $id, MapQuery $query): PointOfInterestResource
    {
        return new PointOfInterestResource($query->pointOfInterest($id));
    }

    public function locate(NearbyRequest $request, GeographyLocator $locator): JsonResponse
    {
        /** @var GeoPoint $point */
        $point = $request->point();
        $zones = $locator->zones($point);
        $cityId = $locator->locate($point)['city_id'];
        $city = $cityId === null ? null : app(MapQuery::class)->city($cityId);

        return response()->json(['data' => [
            'city' => $city === null ? null : (new CityResource($city))->resolve($request),
            'zones' => ZoneResource::collection($zones)->resolve($request),
        ]]);
    }
}
