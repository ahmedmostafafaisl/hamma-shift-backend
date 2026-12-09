<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Actions\ArchiveOutletRecord;
use App\Modules\Outlets\Actions\ChangeOutletStatus;
use App\Modules\Outlets\Actions\SaveOutlet;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Http\Requests\AdminOutletListRequest;
use App\Modules\Outlets\Http\Requests\OutletRequest;
use App\Modules\Outlets\Http\Resources\AdminOutletResource;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Queries\AdminOutletQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class OutletController
{
    public function index(AdminOutletListRequest $request, AdminOutletQuery $query): AnonymousResourceCollection
    {
        /** @var array{status?: string, category?: string, city?: string, q?: string|null, trashed?: string, per_page?: int} $filters */
        $filters = $request->validated();

        return AdminOutletResource::collection($query->paginate($filters));
    }

    public function show(Request $request, string $id): AdminOutletResource
    {
        Gate::forUser($request->user())->authorize('view', Outlet::class);

        return new AdminOutletResource(
            Outlet::withTrashed()->with(['badges', 'media', 'branches.hours', 'branches.hourExceptions'])->findOrFail($id),
        );
    }

    public function store(OutletRequest $request, SaveOutlet $action): JsonResponse
    {
        return (new AdminOutletResource($action->execute(self::actor($request), null, $request->modelAttributes())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(OutletRequest $request, string $id, SaveOutlet $action): AdminOutletResource
    {
        return new AdminOutletResource($action->execute(self::actor($request), Outlet::query()->findOrFail($id), $request->modelAttributes()));
    }

    public function destroy(Request $request, string $id, ArchiveOutletRecord $action): Response
    {
        Gate::forUser($request->user())->authorize('delete', Outlet::class);
        $action->delete(self::actor($request), Outlet::query()->findOrFail($id));

        return response()->noContent();
    }

    public function restore(Request $request, string $id, ArchiveOutletRecord $action): AdminOutletResource
    {
        Gate::forUser($request->user())->authorize('restore', Outlet::class);
        $outlet = Outlet::onlyTrashed()->findOrFail($id);
        $action->restore(self::actor($request), $outlet);

        return new AdminOutletResource($outlet->refresh());
    }

    public function changeStatus(Request $request, string $id, ChangeOutletStatus $action): AdminOutletResource
    {
        Gate::forUser($request->user())->authorize('update', Outlet::class);

        $target = match (true) {
            $request->routeIs('*.publish') => OutletStatus::Published,
            $request->routeIs('*.suspend') => OutletStatus::Suspended,
            default => OutletStatus::Draft,
        };

        return new AdminOutletResource($action->execute(self::actor($request), Outlet::query()->findOrFail($id), $target));
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
