<?php

declare(strict_types=1);

namespace App\Modules\Diary\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The user's own targets (decision D6). Null means automatic.
 *
 * @property string $user_id
 * @property int|null $calorie_target
 * @property int|null $water_target_ml
 */
final class DiarySetting extends Model
{
    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['calorie_target' => 'integer', 'water_target_ml' => 'integer'];
    }
}
