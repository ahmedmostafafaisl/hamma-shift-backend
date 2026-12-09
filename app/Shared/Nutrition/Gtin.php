<?php

declare(strict_types=1);

namespace App\Shared\Nutrition;

/** GS1 barcode numbers (GTIN-8, -12, -13, -14) with check-digit validation. */
final class Gtin
{
    public static function isValid(string $code): bool
    {
        if (preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $code) !== 1) {
            return false;
        }

        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;

        foreach (array_reverse($digits) as $i => $digit) {
            $sum += $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
    }

    /** One stored form: GTIN-14 with leading zeros, so EAN-13 and UPC-A of a product match. */
    public static function normalize(string $code): string
    {
        return str_pad($code, 14, '0', STR_PAD_LEFT);
    }
}
