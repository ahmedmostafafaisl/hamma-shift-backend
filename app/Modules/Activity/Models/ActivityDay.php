<?php

declare(strict_types=1);

namespace App\Modules\Activity\Models;

use App\Modules\Activity\Enums\ActivitySource;
use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * One day's totals from one source (docs/api/activity.md §2). Personal data, owner-only.
 *
 * @property string $id
 * @property string $user_id
 * @property CarbonImmutable $date
 * @property ActivitySource $source
 * @property int $steps
 * @property int|null $distance_m
 * @property int|null $active_kcal
 * @property int|null $active_minutes
 * @property CarbonImmutable $synced_at
 */
final class ActivityDay extends Model implements OwnedByUser
{
    use HasUlids;

    /** Measures in display order; steps is required (A2). */
    public const MEASURES = ['steps', 'distance_m', 'active_kcal', 'active_minutes'];

    /** Upper bounds per day (§1). */
    public const MAXIMA = ['steps' => 100000, 'distance_m' => 150000, 'active_kcal' => 5000, 'active_minutes' => 1440];

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'source' => ActivitySource::class,
            'steps' => 'integer',
            'distance_m' => 'integer',
            'active_kcal' => 'integer',
            'active_minutes' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
