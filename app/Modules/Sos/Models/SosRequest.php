<?php

declare(strict_types=1);

namespace App\Modules\Sos\Models;

use App\Modules\Sos\Enums\SosKind;
use App\Modules\Sos\Enums\SosStatus;
use App\Shared\Contracts\OwnedByUser;
use App\Shared\Health\HealthEncrypted;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;

/**
 * An emergency request with its snapshot (ADR-007, docs/api/sos.md §2).
 *
 * @property string $id
 * @property string|null $user_id
 * @property SosStatus $status
 * @property SosKind $kind
 * @property string|null $note
 * @property Point $location
 * @property int|null $accuracy_m
 * @property string|null $city_id
 * @property string|null $zone_id
 * @property bool $outside_service_area
 * @property string|null $name
 * @property string|null $phone
 * @property string $locale
 * @property array<string, mixed>|null $medical_snapshot
 * @property string|null $acknowledged_by
 * @property CarbonImmutable|null $acknowledged_at
 * @property string|null $closed_by
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class SosRequest extends Model implements OwnedByUser
{
    use HasSpatial;
    use HasUlids;

    /** ADR-007: operators may open an SOS while it is active and this long after closing. */
    public const OPERATOR_WINDOW_HOURS = 24;

    /** ADR-005: an active SOS this recent is returned instead of a new one. */
    public const REUSE_MINUTES = 10;

    protected $table = 'sos_requests';

    protected $guarded = ['id'];

    /** Never serialised by accident. */
    protected $hidden = ['medical_snapshot', 'note', 'name', 'phone'];

    public function ownerId(): string
    {
        return (string) $this->user_id;
    }

    /** @return HasMany<SosLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(SosLocation::class, 'sos_id');
    }

    /** @return HasMany<SosNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(SosNote::class, 'sos_id');
    }

    /** @return HasMany<SosNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(SosNotification::class, 'sos_id');
    }

    /** Active, or closed less than 24 hours ago (ADR-007 operator window). */
    public function withinOperatorWindow(): bool
    {
        return $this->status->isActive()
            || ($this->closed_at !== null && $this->closed_at->gt(now()->subHours(self::OPERATOR_WINDOW_HOURS)));
    }

    protected function casts(): array
    {
        return [
            'status' => SosStatus::class,
            'kind' => SosKind::class,
            'note' => 'encrypted',
            'location' => Point::class,
            'accuracy_m' => 'integer',
            'outside_service_area' => 'boolean',
            'name' => 'encrypted',
            'phone' => 'encrypted',
            'medical_snapshot' => HealthEncrypted::class.':json',
            'acknowledged_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
