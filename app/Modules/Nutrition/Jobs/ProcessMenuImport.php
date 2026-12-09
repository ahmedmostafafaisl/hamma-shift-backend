<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Jobs;

use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Nutrition\Services\MenuImportReader;
use App\Modules\Nutrition\Services\MenuImportRow;
use App\Shared\Queue\Queues;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Decision N10: processes a menu import row by row on the `low` queue and writes the report. */
final class ProcessMenuImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** The report keeps at most this many row errors. */
    public const MAX_REPORTED_ERRORS = 500;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly string $importId)
    {
        $this->onQueue(Queues::LOW);
    }

    public function handle(MenuImportReader $reader, MenuImportRow $importer): void
    {
        $import = NutritionImport::query()->find($this->importId);

        if ($import === null || $import->status !== 'queued' || $import->file_path === null) {
            return;
        }

        $import->forceFill(['status' => 'processing'])->save();
        $path = Storage::disk(NutritionImport::DISK)->path($import->file_path);
        $extension = pathinfo($import->file_path, PATHINFO_EXTENSION);
        $counts = ['rows' => 0, 'created' => 0, 'updated' => 0, 'failed' => 0];
        $errors = [];

        try {
            $missing = $reader->missingColumns($path, $extension);

            if ($missing !== []) {
                $this->finish($import, 'failed', $counts, [['row' => 1, 'column' => implode(',', $missing), 'message' => self::text('validation.required', ['attribute' => implode(', ', $missing)])]]);

                return;
            }

            foreach ($reader->rows($path, $extension) as $number => $row) {
                if (++$counts['rows'] > NutritionImport::MAX_ROWS) {
                    $this->finish($import, 'failed', ['rows' => $counts['rows'] - 1] + $counts, [['row' => $number, 'column' => null, 'message' => self::text('validation.max.array', ['attribute' => 'rows', 'max' => (string) NutritionImport::MAX_ROWS])]]);

                    return;
                }

                try {
                    $result = $importer->apply($import->outlet_id, $row, $import->dry_run);

                    if ($result !== 'unchanged') {
                        $counts[$result]++;
                    }
                } catch (ValidationException $e) {
                    $counts['failed']++;

                    foreach ($e->errors() as $column => $messages) {
                        if (count($errors) < self::MAX_REPORTED_ERRORS) {
                            $errors[] = ['row' => $number, 'column' => $column, 'message' => (string) ($messages[0] ?? '')];
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Menu import failed', ['import_id' => $import->id, 'exception' => $e::class]);
            $this->finish($import, 'failed', $counts, [...$errors, ['row' => 0, 'column' => null, 'message' => self::text('nutrition::errors.IMPORT_UNREADABLE')]]);

            return;
        }

        $this->finish($import, 'completed', $counts, $errors);
    }

    /**
     * @param  array{rows: int, created: int, updated: int, failed: int}  $counts
     * @param  list<array{row: int, column: string|null, message: string}>  $errors
     */
    private function finish(NutritionImport $import, string $status, array $counts, array $errors): void
    {
        $import->forceFill($counts + ['status' => $status, 'errors' => $errors])->save();
    }

    /** @param  array<string, string>  $replace */
    private static function text(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
