<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Resources;

use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Models\BranchHourException;
use App\Shared\Geo\GeoPoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Branch */
final class AdminBranchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'outlet_id' => $this->outlet_id,
            'city_id' => $this->city_id,
            'name' => $this->getTranslations('name') ?: null,
            'address' => $this->getTranslations('address'),
            'location' => GeoPoint::fromPoint($this->location)->toArray(),
            'phone' => $this->phone,
            'is_open_24h' => $this->is_open_24h,
            'status' => $this->status->value,
            'hours' => $this->hours->map(fn (BranchHour $h): array => [
                'day_of_week' => $h->day_of_week,
                'opens_at' => substr($h->opens_at, 0, 5),
                'closes_at' => substr($h->closes_at, 0, 5),
            ])->values()->all(),
            'hour_exceptions' => $this->hourExceptions->map(fn (BranchHourException $e): array => [
                'id' => $e->id,
                'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on->toDateString(),
                'label' => $e->getTranslations('label') ?: null,
                'is_closed' => $e->is_closed,
                'hours' => $e->hours,
            ])->values()->all(),
            'deleted_at' => $this->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
