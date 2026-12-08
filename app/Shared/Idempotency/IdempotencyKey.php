<?php

declare(strict_types=1);

namespace App\Shared\Idempotency;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A stored successful response for one (owner, scope, Idempotency-Key). Pruned after expiry
 * by `php artisan model:prune` (scheduled hourly in routes/console.php).
 *
 * @property int $id
 * @property string $owner
 * @property string $scope
 * @property string $key
 * @property string $request_hash
 * @property int|null $response_status
 * @property string|null $response_body
 * @property string|null $response_content_type
 * @property Carbon $expires_at
 */
final class IdempotencyKey extends Model
{
    use MassPrunable;

    protected $table = 'idempotency_keys';

    protected $guarded = ['id'];

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }

    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
