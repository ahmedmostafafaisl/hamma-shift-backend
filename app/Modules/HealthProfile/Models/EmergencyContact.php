<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Models;

use App\Modules\HealthProfile\Database\Factories\EmergencyContactFactory;
use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\Identity\Models\User;
use App\Shared\Contracts\OwnedByUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone to tell in an SOS (ADR-007: name, time and a location link only, never medical data).
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $phone
 * @property Relationship $relationship
 * @property int $position
 */
final class EmergencyContact extends Model implements OwnedByUser
{
    /** @use HasFactory<EmergencyContactFactory> */
    use HasFactory;

    use HasUlids;

    public const MAX_PER_USER = 5;

    protected $table = 'emergency_contacts';

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): EmergencyContactFactory
    {
        return EmergencyContactFactory::new();
    }

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'phone' => 'encrypted',
            'relationship' => Relationship::class,
            'position' => 'integer',
        ];
    }
}
