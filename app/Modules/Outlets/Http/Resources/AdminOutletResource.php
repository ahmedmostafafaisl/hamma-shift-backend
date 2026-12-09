<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Resources;

use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Models\OutletBadgeGrant;
use App\Modules\Outlets\Services\MediaUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Dashboard view of an outlet, with every translation (ADR-006).
 *
 * @mixin Outlet
 */
final class AdminOutletResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'name' => $this->getTranslations('name'),
            'description' => $this->getTranslations('description') ?: null,
            'phone' => $this->phone,
            'website' => $this->website,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toIso8601ZuluString(),
            'badges' => $this->badges->map(fn (OutletBadgeGrant $g): array => [
                'badge' => $g->badge->value,
                'granted_by' => $g->granted_by,
                'granted_at' => $g->granted_at->toIso8601ZuluString(),
                'note' => $g->note,
            ])->values()->all(),
            'logo' => MediaUrls::of($this->getFirstMedia('logo')),
            'cover' => MediaUrls::of($this->getFirstMedia('cover')),
            'gallery' => $this->getMedia('gallery')->map(fn (Media $m): ?array => MediaUrls::of($m))->values()->all(),
            'branches_count' => $this->whenCounted('branches'),
            'branches' => AdminBranchResource::collection($this->whenLoaded('branches')),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
            'deleted_at' => $this->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
