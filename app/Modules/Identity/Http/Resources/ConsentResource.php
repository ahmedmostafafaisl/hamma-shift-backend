<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\Consent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One managed purpose and the user's current grant (if any).
 *
 * @property array{purpose: ConsentPurpose, consent: Consent|null} $resource
 */
final class ConsentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        ['purpose' => $purpose, 'consent' => $consent] = $this->resource;

        return [
            'purpose' => $purpose->value,
            'granted' => $consent !== null,
            'policy_version' => $consent?->policy_version,
            'current_version' => $purpose->currentVersion(),
            'granted_at' => $consent?->granted_at->toIso8601ZuluString(),
        ];
    }
}
