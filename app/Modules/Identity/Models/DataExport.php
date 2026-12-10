<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/**
 * A copy of a user's data (DL7–DL9). The file is encrypted with the health key and deleted when
 * the export expires; the row stays as `expired`.
 *
 * @property string $id
 * @property string $user_id
 * @property string $status queued|ready|failed|expired
 * @property string|null $file_path
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable $created_at
 */
final class DataExport extends Model implements OwnedByUser
{
    use HasUlids;
    use Prunable;

    public const DISK = 'local';

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('status', 'ready')->where('expires_at', '<', now());
    }

    /** The file goes; the row stays, so the user sees the export expired. */
    public function prune(): bool
    {
        if ($this->file_path !== null) {
            Storage::disk(self::DISK)->delete($this->file_path);
        }

        return $this->forceFill(['status' => 'expired', 'file_path' => null])->save();
    }

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
