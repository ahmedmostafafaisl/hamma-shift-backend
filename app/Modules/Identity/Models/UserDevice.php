<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Enums\DevicePlatform;
use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One signed-in phone (ADR-003). Deleting its Sanctum token deletes this row (FK cascade).
 *
 * @property string $id
 * @property string $user_id
 * @property int $token_id
 * @property string $device_id
 * @property DevicePlatform $platform
 * @property string|null $name
 * @property string|null $app_version
 * @property string|null $push_token
 * @property CarbonImmutable|null $last_used_at
 */
final class UserDevice extends Model implements OwnedByUser
{
    use HasUlids;

    protected $table = 'user_devices';

    protected $guarded = ['id'];

    protected $hidden = ['push_token'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'push_token' => 'encrypted',
            'last_used_at' => 'datetime',
        ];
    }
}
