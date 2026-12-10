<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Actions\ManageMenuSections;
use App\Modules\Nutrition\Http\Requests\MenuSectionRequest;
use App\Modules\Nutrition\Http\Resources\MenuSectionResource;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class MenuSectionController
{
    public function index(Request $request, string $outlet): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;

        return MenuSectionResource::collection(MenuSection::query()->where('outlet_id', $outletId)->orderBy('position')->orderBy('id')->get());
    }

    public function store(MenuSectionRequest $request, string $outlet, ManageMenuSections $action): JsonResponse
    {
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;

        return (new MenuSectionResource($action->save(self::actor($request), $outletId, null, $request->modelAttributes())))
            ->response()->setStatusCode(201);
    }

    public function update(MenuSectionRequest $request, string $id, ManageMenuSections $action): MenuSectionResource
    {
        $section = MenuSection::query()->findOrFail($id);

        return new MenuSectionResource($action->save(self::actor($request), $section->outlet_id, $section, $request->modelAttributes()));
    }

    public function destroy(Request $request, string $id, ManageMenuSections $action): Response
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $action->delete(self::actor($request), MenuSection::query()->findOrFail($id));

        return response()->noContent();
    }

    public function order(MenuSectionRequest $request, string $outlet, ManageMenuSections $action): AnonymousResourceCollection
    {
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;
        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', (array) $request->validated('ids')));
        $action->reorder(self::actor($request), $outletId, $ids);

        return MenuSectionResource::collection(MenuSection::query()->where('outlet_id', $outletId)->orderBy('position')->get());
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
