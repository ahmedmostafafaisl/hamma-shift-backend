<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ADR-007 append-only log of access to health data and SOS snapshots.
 * Rows are only ever inserted: updates and deletes are refused.
 *
 * @property string $id
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string $subject_user_id
 * @property string $category
 * @property string|null $record_id
 * @property string $action
 * @property string $reason
 * @property string|null $request_id
 * @property string|null $ip
 */
final class HealthAccessLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'health_access_logs';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Health access logs are append-only.'));
        self::deleting(fn (): never => throw new LogicException('Health access logs are append-only.'));
    }
}
