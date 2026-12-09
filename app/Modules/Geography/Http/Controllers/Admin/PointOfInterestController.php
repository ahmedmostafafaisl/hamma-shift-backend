<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Controllers\Admin;

use App\Modules\Geography\Actions\ArchiveGeographyRecord;
use App\Modules\Geography\Actions\SavePointOfInterest;
use App\Modules\Geography\Http\Requests\AdminListRequest;
use App\Modules\Geography\Http\Requests\PointOfInterestRequest;
use App\Modules\Geography\Http\Resources\AdminGeographyResource;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Queries\AdminGeographyQuery;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class PointOfInterestController
{
    public function index(AdminListRequest $request, AdminGeographyQuery $query): AnonymousResourceCollection
    {
        /** @var array{city?: string, type?: string, search?: string|null, trashed?: string, per_page?: int} $filters */
        $filters = $request->validated();

        return AdminGeographyResource::collection($query->pointsOfInterest($filters));
    }

    public function show(Request $request, string $id): AdminGeographyResource
    {
        Gate::forUser($request->user())->authorize('view', PointOfInterest::class);

        return new AdminGeographyResource(PointOfInterest::withTrashed()->findOrFail($id));
    }

    public function store(PointOfInterestRequest $request, SavePointOfInterest $action): JsonResponse
    {
        return (new AdminGeographyResource($action->execute(self::actor($request), null, $request->modelAttributes())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(PointOfInterestRequest $request, string $point, SavePointOfInterest $action): AdminGeographyResource
    {
        return new AdminGeographyResource($action->execute(self::actor($request), PointOfInterest::query()->findOrFail($point), $request->modelAttributes()));
    }

    public function destroy(Request $request, string $id, ArchiveGeographyRecord $action): Response
    {
        Gate::forUser($request->user())->authorize('delete', PointOfInterest::class);
        $action->delete(self::actor($request), PointOfInterest::query()->findOrFail($id));

        return response()->noContent();
    }

    public function restore(Request $request, string $id, ArchiveGeographyRecord $action): AdminGeographyResource
    {
        Gate::forUser($request->user())->authorize('restore', PointOfInterest::class);
        $record = PointOfInterest::onlyTrashed()->findOrFail($id);
        $action->restore(self::actor($request), $record);

        return new AdminGeographyResource($record->refresh());
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
