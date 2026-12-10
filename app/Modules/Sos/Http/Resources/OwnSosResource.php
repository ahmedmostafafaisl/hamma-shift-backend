<?php

declare(strict_types=1);

namespace App\Modules\Sos\Http\Resources;

use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The user's own view. IDs, status and times only — this is also what the idempotency table
 * stores, so it never carries health data (ADR-005).
 *
 * @mixin SosRequest
 */
final class OwnSosResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var SosRequest $sos */
        $sos = $this->resource;

        return [
            'id' => $sos->id,
            'status' => $sos->status->value,
            'kind' => $sos->kind->value,
            'created_at' => $sos->created_at->toIso8601ZuluString(),
            'acknowledged_at' => $sos->acknowledged_at?->toIso8601ZuluString(),
            'closed_at' => $sos->closed_at?->toIso8601ZuluString(),
            'contacts_notified' => SosNotification::query()->where('sos_id', $sos->id)->where('event', 'requested')
                ->where('channel', 'sms')->where('status', 'sent')->count(),
        ];
    }
}
