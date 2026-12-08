<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property Carbon $available_at
 * @property Carbon|null $dispatched_at
 * @property string|null $last_error
 * @property Carbon $created_at
 */
final class OutboxMessage extends Model
{
    use MassPrunable;

    public const PENDING = 'pending';

    public const DISPATCHED = 'dispatched';

    protected $table = 'outbox_messages';

    protected $guarded = ['id'];

    /**
     * Delivered messages are kept for config('outbox.retention_days') for investigation, then pruned.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()
            ->where('status', self::DISPATCHED)
            ->where('dispatched_at', '<', now()->subDays((int) config('outbox.retention_days', 7)));
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'dispatched_at' => 'datetime',
        ];
    }
}
