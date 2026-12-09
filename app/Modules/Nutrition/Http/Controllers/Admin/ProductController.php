<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Actions\ManageProducts;
use App\Modules\Nutrition\Http\Requests\AdminListRequest;
use App\Modules\Nutrition\Http\Requests\ProductRequest;
use App\Modules\Nutrition\Http\Resources\AdminProductResource;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Queries\AdminNutritionQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class ProductController
{
    public function index(AdminListRequest $request, AdminNutritionQuery $query): AnonymousResourceCollection
    {
        $q = $request->validated('q');

        return AdminProductResource::collection($query->products(
            is_string($q) ? $q : null,
            $request->input('filter.trashed') === 'with',
            $request->perPage(),
        ));
    }

    public function show(Request $request, string $id): AdminProductResource
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);

        return new AdminProductResource(self::load($id));
    }

    public function store(ProductRequest $request, ManageProducts $action): JsonResponse
    {
        $product = $action->save(self::actor($request), null, $request->modelAttributes());

        return (new AdminProductResource(self::load($product->id)))->response()->setStatusCode(201);
    }

    public function update(ProductRequest $request, string $id, ManageProducts $action): AdminProductResource
    {
        $action->save(self::actor($request), Product::query()->findOrFail($id), $request->modelAttributes());

        return new AdminProductResource(self::load($id));
    }

    public function destroy(Request $request, string $id, ManageProducts $action): Response
    {
        Gate::forUser($request->user())->authorize('manage', MenuItem::class);
        $action->archive(self::actor($request), Product::query()->findOrFail($id));

        return response()->noContent();
    }

    private static function load(string $id): Product
    {
        return Product::withTrashed()->with(['currentNutrition', 'pendingNutrition'])->findOrFail($id);
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
