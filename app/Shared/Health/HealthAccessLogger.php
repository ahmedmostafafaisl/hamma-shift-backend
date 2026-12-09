<?php

declare(strict_types=1);

namespace App\Shared\Health;

use Illuminate\Support\Facades\Context;

/**
 * ADR-007: records who touched whose health data. The owner reading their own data is not
 * logged; changes by the owner, and any read, export or delete by staff or the system, are.
 */
final class HealthAccessLogger
{
    public const ACTOR_USER = 'user';

    public const ACTOR_STAFF = 'staff';

    public const ACTOR_SYSTEM = 'system';

    public function record(
        string $actorType,
        ?string $actorId,
        string $subjectUserId,
        string $category,
        string $action,
        string $reason,
        ?string $recordId = null,
    ): void {
        $requestId = Context::get('request_id');

        HealthAccessLog::query()->create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'subject_user_id' => $subjectUserId,
            'category' => $category,
            'record_id' => $recordId,
            'action' => $action,
            'reason' => $reason,
            'request_id' => is_string($requestId) ? $requestId : null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
