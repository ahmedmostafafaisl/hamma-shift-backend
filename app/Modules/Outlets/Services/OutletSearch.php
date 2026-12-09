<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Outlet;
use App\Shared\Search\ArabicSearchNormalizer;

/**
 * Decision O7: text search through Laravel Scout (database engine, FULLTEXT on the normalised
 * columns). It only returns outlet IDs; callers apply location and filters in SQL, so moving to
 * Meilisearch later only changes the Scout driver.
 */
final readonly class OutletSearch
{
    public const MAX_RESULTS = 200;

    public function __construct(private ArabicSearchNormalizer $normalizer) {}

    /** @return list<string> published outlet IDs, best match first (empty when nothing matches) */
    public function ids(string $query, int $limit = self::MAX_RESULTS): array
    {
        $normalized = $this->normalizer->normalize($query);

        if ($normalized === '') {
            return [];
        }

        $keys = Outlet::search($normalized)
            ->query(fn ($q) => $q->where('status', OutletStatus::Published->value))
            ->take($limit)
            ->keys();

        return array_values(array_map(strval(...), $keys->all()));
    }
}
