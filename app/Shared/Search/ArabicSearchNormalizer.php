<?php

declare(strict_types=1);

namespace App\Shared\Search;

/**
 * ADR-002 normaliser N2 (search variant V2). Used for the search columns when a record is saved
 * and for the user's query, so both sides match. Stored text is never changed.
 */
final class ArabicSearchNormalizer
{
    /** Longest first, so وال wins over ال. */
    private const ARTICLE_PREFIXES = ['وال', 'بال', 'كال', 'فال', 'لل', 'ال'];

    private const MIN_LETTERS_AFTER_PREFIX = 3;

    private const LETTER_MAP = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه',
        'ى' => 'ي',
        'ی' => 'ي', 'ک' => 'ك',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        // Diacritics (harakat, superscript alef, Quranic marks) and tatweel.
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = strtr($text, self::LETTER_MAP);
        $text = mb_strtolower($text);
        // Anything that is not a letter or digit separates words.
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        $words = array_filter(explode(' ', $text), fn (string $word): bool => $word !== '');

        return implode(' ', array_map($this->stripArticle(...), $words));
    }

    /** Joins several texts (e.g. name and labels) into one normalised search value. */
    public function normalizeAll(string ...$texts): string
    {
        return trim(implode(' ', array_map($this->normalize(...), $texts)));
    }

    private function stripArticle(string $word): string
    {
        foreach (self::ARTICLE_PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= self::MIN_LETTERS_AFTER_PREFIX) {
                return mb_substr($word, mb_strlen($prefix));
            }
        }

        return $word;
    }
}
