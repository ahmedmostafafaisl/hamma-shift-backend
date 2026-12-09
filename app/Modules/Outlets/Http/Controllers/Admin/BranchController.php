<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Actions\ArchiveOutletRecord;
use App\Modules\Outlets\Actions\ReplaceBranchHours;
use App\Modules\Outlets\Actions\SaveBranch;
use App\Modules\Outlets\Actions\SaveHourException;
use App\Modules\Outlets\Http\Requests\BranchHoursRequest;
use App\Modules\Outlets\Http\Requests\BranchRequest;
use App\Modules\Outlets\Http\Resources\AdminBranchResource;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHourException;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class BranchController
{
    public function store(BranchRequest $request, string $outlet, SaveBranch $action): JsonResponse
    {
        $model = Outlet::query()->findOrFail($outlet);
        $branch = $action->execute(self::actor($request), $model, null, $request->modelAttributes());

        return (new AdminBranchResource($branch->load(['hours', 'hourExceptions'])))->response()->setStatusCode(201);
    }

    public function update(BranchRequest $request, string $branch, SaveBranch $action): AdminBranchResource
    {
        $model = Branch::query()->findOrFail($branch);
        $outlet = Outlet::withTrashed()->findOrFail($model->outlet_id);
        $saved = $action->execute(self::actor($request), $outlet, $model, $request->modelAttributes());

        return new AdminBranchResource($saved->load(['hours', 'hourExceptions']));
    }

    public function destroy(Request $request, string $id, ArchiveOutletRecord $action): Response
    {
        Gate::forUser($request->user())->authorize('delete', Branch::class);
        $action->delete(self::actor($request), Branch::query()->findOrFail($id));

        return response()->noContent();
    }

    public function restore(Request $request, string $id, ArchiveOutletRecord $action): AdminBranchResource
    {
        Gate::forUser($request->user())->authorize('restore', Branch::class);
        $branch = Branch::onlyTrashed()->findOrFail($id);
        $action->restore(self::actor($request), $branch);

        return new AdminBranchResource($branch->refresh()->load(['hours', 'hourExceptions']));
    }

    public function hours(BranchHoursRequest $request, string $id, ReplaceBranchHours $action): AdminBranchResource
    {
        /** @var list<array{day_of_week: int, opens_at: string, closes_at: string}> $hours */
        $hours = $request->validated('hours');
        $branch = $action->execute(self::actor($request), Branch::query()->findOrFail($id), $request->boolean('is_open_24h'), $hours);

        return new AdminBranchResource($branch->load(['hours', 'hourExceptions']));
    }

    public function storeException(BranchHoursRequest $request, string $id, SaveHourException $action): JsonResponse
    {
        $branch = Branch::query()->findOrFail($id);
        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $action->execute(self::actor($request), $branch, null, $data);

        return (new AdminBranchResource($branch->load(['hours', 'hourExceptions'])))->response()->setStatusCode(201);
    }

    public function updateException(BranchHoursRequest $request, int $id, SaveHourException $action): AdminBranchResource
    {
        $exception = BranchHourException::query()->findOrFail($id);
        $branch = Branch::query()->findOrFail($exception->branch_id);
        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $action->execute(self::actor($request), $branch, $exception, $data);

        return new AdminBranchResource($branch->load(['hours', 'hourExceptions']));
    }

    public function destroyException(Request $request, int $id, SaveHourException $action): Response
    {
        Gate::forUser($request->user())->authorize('update', Branch::class);
        $action->delete(self::actor($request), BranchHourException::query()->findOrFail($id));

        return response()->noContent();
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
