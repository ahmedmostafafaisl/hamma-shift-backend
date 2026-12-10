<?php

declare(strict_types=1);

namespace App\Modules\Sos\Services;

use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Health\HealthAccessLogger;

/**
 * DL7: the user's own SOS requests with their snapshot (their own data). Never staff notes or
 * operator details. Reading a medical snapshot for it is logged (export).
 */
final readonly class SosExporter implements UserDataExporter
{
    public function __construct(private HealthAccessLogger $logger) {}

    public function section(): string
    {
        return 'sos';
    }

    public function export(string $userId): array
    {
        return ['requests' => SosRequest::query()->where('user_id', $userId)->orderBy('id')->get()->map(function (SosRequest $sos) use ($userId): array {
            if ($sos->medical_snapshot !== null) {
                $this->logger->record(HealthAccessLogger::ACTOR_SYSTEM, null, $userId, 'sos_snapshot', 'export', 'data_export', $sos->id);
            }

            return [
                'id' => $sos->id,
                'status' => $sos->status->value,
                'kind' => $sos->kind->value,
                'note' => $sos->note,
                'location' => ['lat' => $sos->location->latitude, 'lng' => $sos->location->longitude],
                'created_at' => $sos->created_at->toIso8601ZuluString(),
                'acknowledged_at' => $sos->acknowledged_at?->toIso8601ZuluString(),
                'closed_at' => $sos->closed_at?->toIso8601ZuluString(),
                'medical_snapshot' => $sos->medical_snapshot,
            ];
        })->all()];
    }
}
