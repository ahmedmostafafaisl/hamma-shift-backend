<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Resources;

use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Models\OutletBadgeGrant;
use App\Modules\Outlets\Services\MediaUrls;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Short outlet card used in lists and on branch items.
 *
 * @mixin Outlet
 */
final class OutletSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => TranslatedText::of($this->resource, 'name'),
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'badges' => $this->badges->map(fn (OutletBadgeGrant $grant): string => $grant->badge->value)->values()->all(),
            'logo' => MediaUrls::of($this->getFirstMedia('logo')),
            'branches_in_city' => $this->when(isset($this->resource->getAttributes()['branches_in_city']), fn (): int => (int) $this->resource->getAttributes()['branches_in_city']),
        ];
    }
}
