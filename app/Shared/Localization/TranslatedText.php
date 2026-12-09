<?php

declare(strict_types=1);

namespace App\Shared\Localization;

use Illuminate\Database\Eloquent\Model;

/**
 * ADR-006 content fallback for the app API: the request language, then the other launch
 * language, so a field is never empty when either translation exists.
 */
final class TranslatedText
{
    public const LOCALES = ['ar', 'en'];

    public static function of(Model $model, string $attribute): ?string
    {
        if (! method_exists($model, 'getTranslation')) {
            return null;
        }

        $current = app()->getLocale();
        $order = array_values(array_unique([$current, ...self::LOCALES]));

        foreach ($order as $locale) {
            $text = $model->getTranslation($attribute, $locale, false);

            if (is_string($text) && $text !== '') {
                return $text;
            }
        }

        return null;
    }
}
