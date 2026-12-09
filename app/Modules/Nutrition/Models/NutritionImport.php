<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/**
 * A menu import (decision N10) and its report. The uploaded file is deleted after 30 days; the
 * report stays.
 *
 * @property string $id
 * @property string $outlet_id
 * @property string $uploaded_by
 * @property string $file_name
 * @property string|null $file_path
 * @property string $status queued|processing|completed|failed
 * @property bool $dry_run
 * @property int $rows
 * @property int $created
 * @property int $updated
 * @property int $failed
 * @property list<array{row: int, column: string|null, message: string}>|null $errors
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NutritionImport extends Model
{
    use HasUlids;
    use Prunable;

    public const MAX_ROWS = 5000;

    public const DISK = 'local';

    public const FILE_DAYS = 30;

    protected $guarded = ['id'];

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->whereNotNull('file_path')->where('created_at', '<', now()->subDays(self::FILE_DAYS));
    }

    /** Pruning removes the uploaded file only; the import report is kept. */
    public function prune(): bool
    {
        if ($this->file_path !== null) {
            Storage::disk(self::DISK)->delete($this->file_path);
        }

        return $this->forceFill(['file_path' => null])->save();
    }

    protected function casts(): array
    {
        return [
            'dry_run' => 'boolean',
            'rows' => 'integer',
            'created' => 'integer',
            'updated' => 'integer',
            'failed' => 'integer',
            'errors' => 'array',
        ];
    }
}
