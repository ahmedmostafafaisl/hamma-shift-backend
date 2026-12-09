<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Controllers\Admin;

use App\Modules\Geography\Actions\DeleteCity;
use App\Modules\Geography\Actions\SaveCity;
use App\Modules\Geography\Http\Requests\CityRequest;
use App\Modules\Geography\Http\Resources\AdminGeographyResource;
use App\Modules\Geography\Models\City;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CityController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('viewAny', City::class);

        return AdminGeographyResource::collection(City::query()->orderBy('position')->orderBy('id')->get());
    }

    public function show(Request $request, string $id): AdminGeographyResource
    {
        Gate::forUser($request->user())->authorize('view', City::class);

        return new AdminGeographyResource(City::query()->findOrFail($id));
    }

    public function store(CityRequest $request, SaveCity $action): JsonResponse
    {
        return (new AdminGeographyResource($action->execute(self::actor($request), null, $request->modelAttributes())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(CityRequest $request, string $city, SaveCity $action): AdminGeographyResource
    {
        return new AdminGeographyResource($action->execute(self::actor($request), City::query()->findOrFail($city), $request->modelAttributes()));
    }

    public function destroy(Request $request, string $id, DeleteCity $action): Response
    {
        Gate::forUser($request->user())->authorize('delete', City::class);
        $action->execute(self::actor($request), City::query()->findOrFail($id));

        return response()->noContent();
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
