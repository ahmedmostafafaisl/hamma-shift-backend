<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Actions\ManageMenuItems;
use App\Modules\Nutrition\Http\Requests\AdminListRequest;
use App\Modules\Nutrition\Http\Requests\MenuItemRequest;
use App\Modules\Nutrition\Http\Requests\PhotoRequest;
use App\Modules\Nutrition\Http\Resources\AdminMenuItemResource;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Queries\AdminNutritionQuery;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

final class MenuItemController
{
    public function index(AdminListRequest $request, string $outlet, AdminNutritionQuery $query): AnonymousResourceCollection
    {
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;
        $q = $request->validated('q');

        return AdminMenuItemResource::collection($query->menuItems(
            $outletId,
            is_string($q) ? $q : null,
            $request->input('filter.trashed') === 'with',
            $request->perPage(),
        ));
    }

    public function show(Request $request, string $id): AdminMenuItemResource
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);

        return new AdminMenuItemResource(self::load($id));
    }

    public function store(MenuItemRequest $request, string $outlet, ManageMenuItems $action): JsonResponse
    {
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;
        $item = $action->save(self::actor($request), $outletId, null, $request->modelAttributes());

        return (new AdminMenuItemResource(self::load($item->id)))->response()->setStatusCode(201);
    }

    public function update(MenuItemRequest $request, string $id, ManageMenuItems $action): AdminMenuItemResource
    {
        $item = MenuItem::query()->findOrFail($id);
        $action->save(self::actor($request), $item->outlet_id, $item, $request->modelAttributes());

        return new AdminMenuItemResource(self::load($id));
    }

    public function destroy(Request $request, string $id, ManageMenuItems $action): Response
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $action->archive(self::actor($request), MenuItem::query()->findOrFail($id));

        return response()->noContent();
    }

    public function restore(Request $request, string $id, ManageMenuItems $action): AdminMenuItemResource
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $action->restore(self::actor($request), MenuItem::onlyTrashed()->findOrFail($id));

        return new AdminMenuItemResource(self::load($id));
    }

    public function storePhoto(PhotoRequest $request, string $id, ManageMenuItems $action): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $action->uploadPhoto(self::actor($request), MenuItem::query()->findOrFail($id), $file);

        return (new AdminMenuItemResource(self::load($id)))->response()->setStatusCode(201);
    }

    public function destroyPhoto(Request $request, string $id, ManageMenuItems $action): Response
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $action->deletePhoto(self::actor($request), MenuItem::query()->findOrFail($id));

        return response()->noContent();
    }

    private static function load(string $id): MenuItem
    {
        return MenuItem::withTrashed()->with(['currentNutrition', 'pendingNutrition', 'media'])->findOrFail($id);
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
