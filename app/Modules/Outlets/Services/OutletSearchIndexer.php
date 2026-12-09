<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;
use App\Shared\Search\ArabicSearchNormalizer;

/**
 * Rebuilds an outlet's normalised search columns (ADR-002) from its names, category labels and
 * branch names. Stored text is never changed; only search_ar / search_en are written.
 */
final readonly class OutletSearchIndexer
{
    public function __construct(private ArabicSearchNormalizer $normalizer) {}

    public function rebuild(Outlet $outlet): void
    {
        $branches = Branch::query()->where('outlet_id', $outlet->id)->get();
        $columns = [];

        foreach (['ar' => 'search_ar', 'en' => 'search_en'] as $locale => $column) {
            $texts = [
                (string) $outlet->getTranslation('name', $locale, false),
                $outlet->category->label($locale),
            ];

            foreach ($branches as $branch) {
                $texts[] = (string) $branch->getTranslation('name', $locale, false);
            }

            $columns[$column] = $this->normalizer->normalizeAll(...$texts);
        }

        Outlet::withTrashed()->whereKey($outlet->id)->toBase()->update($columns);
    }
}
