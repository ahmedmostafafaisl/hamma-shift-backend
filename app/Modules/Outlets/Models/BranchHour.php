<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $branch_id
 * @property int $day_of_week 0 = Sunday … 6 = Saturday
 * @property string $opens_at HH:MM:SS
 * @property string $closes_at HH:MM:SS (earlier than opens_at = after midnight)
 */
final class BranchHour extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }
}
