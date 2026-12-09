<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * Dated hours that replace the weekly hours (Ramadan, Hajj, holidays), decision O6.
 *
 * @property int $id
 * @property string $branch_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property bool $is_closed
 * @property list<array{opens_at: string, closes_at: string}>|null $hours
 */
final class BranchHourException extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label'];

    protected $guarded = ['id'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_closed' => 'boolean',
            'hours' => 'array',
        ];
    }
}
