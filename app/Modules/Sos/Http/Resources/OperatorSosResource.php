<?php

declare(strict_types=1);

namespace App\Modules\Sos\Http\Resources;

use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosNote;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What operators see (docs/api/sos.md §4). Never the medical snapshot: that has its own logged
 * endpoint. `detail` adds the location trail, notes and contact notification status.
 *
 * @mixin SosRequest
 */
final class OperatorSosResource extends JsonResource
{
    public bool $detail = false;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var SosRequest $sos */
        $sos = $this->resource;

        $data = [
            'id' => $sos->id,
            'status' => $sos->status->value,
            'kind' => $sos->kind->value,
            'name' => $sos->name,
            'phone' => $sos->phone,
            'locale' => $sos->locale,
            'note' => $sos->note,
            'location' => ['lat' => $sos->location->latitude, 'lng' => $sos->location->longitude],
            'accuracy_m' => $sos->accuracy_m,
            'city_id' => $sos->city_id,
            'zone_id' => $sos->zone_id,
            'outside_service_area' => $sos->outside_service_area,
            'has_medical_snapshot' => $sos->getRawOriginal('medical_snapshot') !== null,
            'previous_false_alarms' => $sos->user_id === null ? 0 : SosRequest::query()->where('user_id', $sos->user_id)
                ->whereKeyNot($sos->id)->where('status', SosStatus::FalseAlarm->value)->count(),
            'created_at' => $sos->created_at->toIso8601ZuluString(),
            'waiting_seconds' => $sos->status === SosStatus::Open ? (int) $sos->created_at->diffInSeconds(now(), true) : null,
            'acknowledged_by' => $sos->acknowledged_by,
            'acknowledged_at' => $sos->acknowledged_at?->toIso8601ZuluString(),
            'closed_by' => $sos->closed_by,
            'closed_at' => $sos->closed_at?->toIso8601ZuluString(),
        ];

        if (! $this->detail) {
            return $data;
        }

        return $data + [
            'trail' => SosLocation::query()->where('sos_id', $sos->id)->orderBy('recorded_at')->orderBy('id')->get()
                ->map(fn (SosLocation $l): array => ['lat' => $l->location->latitude, 'lng' => $l->location->longitude, 'accuracy_m' => $l->accuracy_m, 'recorded_at' => $l->recorded_at->toIso8601ZuluString()])->all(),
            'notes' => SosNote::query()->where('sos_id', $sos->id)->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (SosNote $n): array => ['id' => $n->id, 'author_id' => $n->author_id, 'body' => $n->body, 'created_at' => $n->created_at->toIso8601ZuluString()])->all(),
            'notifications' => SosNotification::query()->where('sos_id', $sos->id)->orderBy('id')->get()
                ->map(fn (SosNotification $n): array => ['event' => $n->event, 'channel' => $n->channel, 'recipient_type' => $n->recipient_type, 'status' => $n->status, 'attempts' => $n->attempts, 'last_error_code' => $n->last_error_code])->all(),
        ];
    }
}
