<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Models\MenuItem;
use App\Shared\Search\ArabicSearchNormalizer;

/** Keeps a menu item's normalised search columns in step with its names (ADR-002; used by M6). */
final readonly class SearchColumns
{
    public function __construct(private ArabicSearchNormalizer $normalizer) {}

    public function rebuild(MenuItem $item): void
    {
        MenuItem::withTrashed()->whereKey($item->id)->toBase()->update([
            'search_ar' => $this->normalizer->normalize((string) $item->getTranslation('name', 'ar', false)),
            'search_en' => $this->normalizer->normalize((string) $item->getTranslation('name', 'en', false)),
        ]);
    }
}
