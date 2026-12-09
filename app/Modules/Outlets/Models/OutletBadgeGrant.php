<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Models;

use App\Modules\Outlets\Enums\OutletBadge;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $outlet_id
 * @property OutletBadge $badge
 * @property string|null $granted_by
 * @property CarbonImmutable $granted_at
 * @property string|null $note
 */
final class OutletBadgeGrant extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'outlet_badges';

    protected $primaryKey = 'outlet_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'badge' => OutletBadge::class,
            'granted_at' => 'datetime',
        ];
    }
}
