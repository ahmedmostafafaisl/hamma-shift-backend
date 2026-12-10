<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Actions\StartMenuImport;
use App\Modules\Nutrition\Http\Requests\ImportRequest;
use App\Modules\Nutrition\Http\Resources\ImportResource;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Nutrition\Services\MenuImportReader;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Decision N10: menu imports. */
final class ImportController
{
    public function store(ImportRequest $request, string $outlet, StartMenuImport $action): JsonResponse
    {
        $outletId = Outlet::withTrashed()->findOrFail($outlet)->id;
        /** @var UploadedFile $file */
        $file = $request->file('file');
        /** @var User $user */
        $user = $request->user();

        return (new ImportResource($action->execute($user, $outletId, $file, $request->boolean('dry_run'))->refresh()))
            ->response()->setStatusCode(202);
    }

    public function show(ImportRequest $request, string $id): ImportResource
    {
        return new ImportResource(NutritionImport::query()->findOrFail($id));
    }

    /** The CSV template: UTF-8 with BOM so Excel opens Arabic correctly, header and one sample row. */
    public function template(ImportRequest $request): StreamedResponse
    {
        $sample = [
            'GRL-001', 'سلطات', 'Salads', 'سلطة دجاج مشوي', 'Grilled chicken salad', '', '',
            'per_serving', '350', 'g', 'طبق', 'Plate',
            '420', '35', '20', '6', '22', '5', '5', '780',
            'milk', 'sesame', 'label', '1',
        ];

        return response()->streamDownload(function () use ($sample): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, MenuImportReader::COLUMNS, ',', '"', '');
            fputcsv($out, $sample, ',', '"', '');
            fclose($out);
        }, 'menu-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
