<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Jobs\ProcessMenuImport;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Nutrition\Services\NutritionAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/** POST /admin/outlets/{id}/menu-imports: stores the file privately and queues the import. */
final readonly class StartMenuImport
{
    public function __construct(private NutritionAudit $audit) {}

    public function execute(User $actor, string $outletId, UploadedFile $file, bool $dryRun): NutritionImport
    {
        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $path = $file->storeAs('nutrition-imports', strtolower((string) Str::ulid()).'.'.$extension, NutritionImport::DISK);

        if ($path === false) {
            throw new RuntimeException('The import file could not be stored.');
        }

        $import = NutritionImport::query()->create([
            'outlet_id' => $outletId,
            'uploaded_by' => $actor->id,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_path' => $path,
            'status' => 'queued',
            'dry_run' => $dryRun,
        ]);

        $this->audit->record($actor, $import, 'menu_import.started', ['outlet_id' => $outletId, 'dry_run' => $dryRun]);
        ProcessMenuImport::dispatch($import->id)->afterCommit();

        return $import;
    }
}
