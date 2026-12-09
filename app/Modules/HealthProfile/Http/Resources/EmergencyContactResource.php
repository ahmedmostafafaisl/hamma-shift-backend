<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Resources;

use App\Modules\HealthProfile\Models\EmergencyContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmergencyContact */
final class EmergencyContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'relationship' => $this->relationship->value,
            'position' => $this->position,
        ];
    }
}
