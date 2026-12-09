<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Resources;

use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\MediaUrls;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The outlet page. `branches` are given already sorted (by distance when a position was sent).
 *
 * @mixin Outlet
 */
final class OutletResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return (new OutletSummaryResource($this->resource))->toArray($request) + [
            'description' => TranslatedText::of($this->resource, 'description'),
            'phone' => $this->phone,
            'website' => $this->website,
            'cover' => MediaUrls::of($this->getFirstMedia('cover')),
            'gallery' => $this->getMedia('gallery')->map(fn (Media $m): ?array => MediaUrls::of($m))->values()->all(),
            'branches' => BranchResource::collection($this->branches)->resolve($request),
        ];
    }
}
