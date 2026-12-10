<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Decision NT2: only the categories a user may turn off. No row = defaults.
 *
 * @property string $user_id
 * @property bool $announcements
 * @property bool $tips
 */
final class NotificationPreference extends Model
{
    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['announcements' => 'boolean', 'tips' => 'boolean'];
    }
}
