<?php

declare(strict_types=1);

namespace App\Modules\Diary\Models;

use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Decision D7: water drunk, in ml.
 *
 * @property string $id
 * @property string $user_id
 * @property int $amount_ml
 * @property CarbonImmutable $consumed_at
 * @property CarbonImmutable $diary_date
 * @property CarbonImmutable|null $created_at
 */
final class WaterEntry extends Model implements OwnedByUser
{
    use HasUlids;

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    protected function casts(): array
    {
        return [
            'amount_ml' => 'integer',
            'consumed_at' => 'datetime',
            'diary_date' => 'date',
        ];
    }
}
