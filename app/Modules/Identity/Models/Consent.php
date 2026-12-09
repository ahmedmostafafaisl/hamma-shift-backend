<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * ADR-007: consent per purpose with the policy version agreed to. Identity records
 * "terms_privacy" at sign-up; health consents reuse this table later.
 *
 * @property int $id
 * @property string $user_id
 * @property string $purpose
 * @property string $policy_version
 * @property CarbonImmutable $granted_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable|null $replaced_at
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
            'replaced_at' => 'datetime',
        ];
    }
}
