<?php

declare(strict_types=1);

use App\Shared\Nutrition\Gtin;

it('accepts GTIN-8, -12, -13 and -14 with a correct check digit', function (string $code) {
    expect(Gtin::isValid($code))->toBeTrue();
})->with(['96385074', '036000291452', '4006381333931', '6281000000014', '06281000000014']);

it('rejects wrong check digits, lengths and non-digits', function (string $code) {
    expect(Gtin::isValid($code))->toBeFalse();
})->with(['6281000000015', '1234567', '12345678901', 'abcdefghijklm', '', '628100000001 4']);

it('normalises to GTIN-14 so EAN-13 and GTIN-14 forms match', function () {
    expect(Gtin::normalize('6281000000014'))->toBe('06281000000014')
        ->and(Gtin::normalize('06281000000014'))->toBe('06281000000014');
});
