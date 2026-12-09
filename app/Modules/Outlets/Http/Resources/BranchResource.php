<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Resources;

use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Services\OpeningHours;
use App\Shared\Geo\GeoPoint;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A branch for the app (docs/api/outlets.md §4). Lists carry the outlet summary; the outlet and
 * branch pages add the weekly hours and the exception that applies today.
 *
 * @mixin Branch
 */
final class BranchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $status = app(OpeningHours::class)->status($this->resource);
        $distance = $this->resource->getAttributes()['distance_m'] ?? null;
        $detail = $request->routeIs('*.outlets.show') || $request->routeIs('*.branches.show');

        return [
            'id' => $this->id,
            'name' => TranslatedText::of($this->resource, 'name'),
            'address' => TranslatedText::of($this->resource, 'address'),
            'location' => GeoPoint::fromPoint($this->location)->toArray(),
            'distance_m' => $this->when($distance !== null, fn (): int => (int) $distance),
            'phone' => $this->phone,
            'status' => $this->status->value,
            'is_open_24h' => $this->is_open_24h,
            'open_now' => $status['open_now'],
            'closes_at' => $status['closes_at'],
            'today_hours' => $this->when($detail, fn (): array => $status['today']),
            'weekly_hours' => $this->when($detail, fn (): array => $this->hours
                ->map(fn (BranchHour $h): array => [
                    'day_of_week' => $h->day_of_week,
                    'opens_at' => substr($h->opens_at, 0, 5),
                    'closes_at' => substr($h->closes_at, 0, 5),
                ])->values()->all()),
            'exception' => $this->when($detail && $status['exception'] !== null, fn (): array => [
                'label' => $status['exception'] !== null ? TranslatedText::of($status['exception'], 'label') : null,
                'starts_on' => $status['exception']?->starts_on->toDateString(),
                'ends_on' => $status['exception']?->ends_on->toDateString(),
                'is_closed' => $status['exception']?->is_closed,
            ]),
            'outlet' => $this->when(! $request->routeIs('*.outlets.show') && $this->relationLoaded('outlet'), fn () => new OutletSummaryResource($this->outlet)),
        ];
    }
}
