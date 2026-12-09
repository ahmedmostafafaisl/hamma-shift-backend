<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\App;

use App\Modules\Nutrition\Actions\LookUpBarcode;
use App\Modules\Nutrition\Http\Requests\MenuRequest;
use App\Modules\Nutrition\Http\Resources\MenuItemDetailResource;
use App\Modules\Nutrition\Http\Resources\MenuItemResource;
use App\Modules\Nutrition\Http\Resources\ProductResource;
use App\Modules\Nutrition\Queries\MenuQuery;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public menus, dishes and barcodes (guests allowed), docs/api/nutrition.md §3. */
final class MenuController
{
    public function menu(MenuRequest $request, string $id, MenuQuery $query): JsonResponse
    {
        $sections = [];

        foreach ($query->menu($id, $request->filters()) as $group) {
            $sections[] = [
                'id' => $group['section']?->id,
                'name' => $group['section'] === null ? null : TranslatedText::of($group['section'], 'name'),
                'items' => MenuItemResource::collection($group['items'])->resolve($request),
            ];
        }

        return response()->json(['data' => ['outlet_id' => $id, 'sections' => $sections]]);
    }

    public function item(string $id, MenuQuery $query): MenuItemDetailResource
    {
        return new MenuItemDetailResource($query->item($id));
    }

    /** Always 200, also when the product was just stored from the vendor. */
    public function barcode(Request $request, string $gtin, LookUpBarcode $action): JsonResponse
    {
        return (new ProductResource($action->execute($gtin)->load('currentNutrition')))->response($request)->setStatusCode(200);
    }
}
