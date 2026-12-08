<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * ADR-007: consent per purpose with the policy version agreed to. Identity records
 * "terms_privacy" at sign-up; health consents reuse this table later.
 *
 * @property int $id
 * @property string $user_id
 * @property string $purpose
 * @property string $policy_version
 * @property Carbon $granted_at
 * @property Carbon|null $withdrawn_at
 * @property string $channel
 */
final class Consent extends Model
{
    public const TERMS_PRIVACY = 'terms_privacy';

    protected $table = 'consents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
