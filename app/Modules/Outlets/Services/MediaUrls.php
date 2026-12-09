<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Public URLs of the generated conversions only; the original is never exposed (decision O8). */
final class MediaUrls
{
    /** @return array{id: int, thumb: string|null, card: string|null, large: string|null}|null */
    public static function of(?Media $media): ?array
    {
        if ($media === null) {
            return null;
        }

        $url = fn (string $conversion): ?string => $media->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : null;

        return [
            'id' => (int) $media->getKey(),
            'thumb' => $url('thumb'),
            'card' => $url('card'),
            'large' => $url('large'),
        ];
    }
}
