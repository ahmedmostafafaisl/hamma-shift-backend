<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/** @mixin UserDevice */
final class DeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $current = $request->user()?->currentAccessToken();

        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'name' => $this->name,
            'app_version' => $this->app_version,
            'last_used_at' => $this->last_used_at?->toIso8601ZuluString(),
            'is_current' => $current instanceof PersonalAccessToken && $current->getKey() === $this->token_id,
        ];
    }
}
