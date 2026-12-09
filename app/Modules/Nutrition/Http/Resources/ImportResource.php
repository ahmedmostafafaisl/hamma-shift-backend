<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\NutritionImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NutritionImport */
final class ImportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var NutritionImport $import */
        $import = $this->resource;

        return [
            'id' => $import->id,
            'outlet_id' => $import->outlet_id,
            'file_name' => $import->file_name,
            'status' => $import->status,
            'dry_run' => $import->dry_run,
            'rows' => $import->rows,
            'created' => $import->created,
            'updated' => $import->updated,
            'failed' => $import->failed,
            'errors' => $import->errors ?? [],
            'created_at' => $import->created_at?->toIso8601ZuluString(),
            'updated_at' => $import->updated_at?->toIso8601ZuluString(),
        ];
    }
}
