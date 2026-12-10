<?php

declare(strict_types=1);

namespace App\Modules\Activity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $user_id
 * @property int|null $step_target
 */
final class ActivitySetting extends Model
{
    /** Decision A6, pending the medical advisor. */
    public const DEFAULT_STEP_TARGET = 7000;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['step_target' => 'integer'];
    }
}
