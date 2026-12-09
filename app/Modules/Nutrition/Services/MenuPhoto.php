<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Models\MenuItem;

/** Public URLs of a dish photo's conversions; the original is never exposed (decision O8). */
final class MenuPhoto
{
    /** @return array{thumb: string|null, card: string|null, large: string|null}|null */
    public static function of(MenuItem $item): ?array
    {
        $media = $item->getFirstMedia('photo');

        if ($media === null) {
            return null;
        }

        $url = fn (string $conversion): ?string => $media->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : null;

        return ['thumb' => $url('thumb'), 'card' => $url('card'), 'large' => $url('large')];
    }
}
