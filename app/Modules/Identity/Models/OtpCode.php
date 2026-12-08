<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code. Neither the destination nor the code is stored in clear text (ADR-003).
 *
 * @property int $id
 * @property string $destination_hash
 * @property OtpChannel $channel
 * @property OtpPurpose $purpose
 * @property string $code_hash
 * @property string|null $user_id
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 */
final class OtpCode extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'otp_codes';

    protected $guarded = ['id'];

    /**
     * Expired or used codes are removed after a day.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now()->subDay());
    }

    protected function casts(): array
    {
        return [
            'channel' => OtpChannel::class,
            'purpose' => OtpPurpose::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
