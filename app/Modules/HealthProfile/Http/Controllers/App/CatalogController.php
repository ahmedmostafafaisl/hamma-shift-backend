<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Controllers\App;

use App\Modules\HealthProfile\Queries\HealthCatalog;
use Illuminate\Http\JsonResponse;

final class CatalogController
{
    public function show(HealthCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->all()]);
    }
}
