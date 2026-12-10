<?php

declare(strict_types=1);

namespace App\Modules\Sos\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Models\SosRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The operator queue (docs/api/sos.md §4), straight from MySQL. Active requests: open first, then
 * acknowledged, oldest first. Closed requests: operators see the last 24 hours, super admins all.
 */
final class OperatorQueue
{
    /** @return LengthAwarePaginator<int, SosRequest> */
    public function list(User $user, bool $closed, ?string $since, int $perPage): LengthAwarePaginator
    {
        $query = SosRequest::query();

        if ($closed) {
            $query->whereNotIn('status', SosStatus::activeValues())
                ->when(! $user->hasRole('super_admin'), fn ($q) => $q->where('closed_at', '>', now()->subHours(SosRequest::OPERATOR_WINDOW_HOURS)))
                ->orderByDesc('closed_at');
        } else {
            $query->whereIn('status', SosStatus::activeValues())
                ->orderByRaw("case when status = 'open' then 0 else 1 end")
                ->orderBy('created_at')
                ->orderBy('id');
        }

        if ($since !== null) {
            $query->where('updated_at', '>=', $since);
        }

        return $query->paginate($perPage);
    }
}
