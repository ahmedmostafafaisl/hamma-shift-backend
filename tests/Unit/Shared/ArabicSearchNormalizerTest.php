<?php

declare(strict_types=1);

use App\Shared\Search\ArabicSearchNormalizer;

/* ADR-002 normaliser N2: every rule, plus the known risks from the prototype. */

it('normalises Arabic and Latin text', function (string $input, string $expected) {
    expect((new ArabicSearchNormalizer)->normalize($input))->toBe($expected);
})->with([
    'diacritics' => ['سَلَطَةٌ', 'سلطه'],
    'tatweel' => ['ســـلطة', 'سلطه'],
    'alef forms' => ['أرز إفطار آيس ٱلله', 'ارز افطار ايس الله'],
    'taa marbuta and alef maqsura' => ['قهوة مشوى', 'قهوه مشوي'],
    'Persian and Urdu letters' => ['چای کیک ی', 'چاي كيك ي'],
    'Arabic-Indic digits' => ['وجبة ١٢٣ ۴۵', 'وجبه 123 45'],
    'Latin lower case' => ['Green SALAD', 'green salad'],
    'punctuation splits words' => ['شاي/قهوة-حليب', 'شاي قهوه حليب'],
    'article ال' => ['السلطة', 'سلطه'],
    'article وال' => ['والسلطة', 'سلطه'],
    'article بال and كال' => ['بالفراولة كالعادة', 'فراوله عاده'],
    'article لل' => ['للبيع', 'بيع'],
    'short word keeps its article' => ['الرز', 'الرز'],
    'كالاماري is stripped like a word (known risk, both sides)' => ['كالاماري', 'اماري'],
    'empty' => ['', ''],
]);

it('normalises the query and the stored value the same way', function () {
    $normalizer = new ArabicSearchNormalizer;

    expect($normalizer->normalize('سلطة'))->toBe($normalizer->normalize('السَّلطه'));
});

it('joins several texts', function () {
    expect((new ArabicSearchNormalizer)->normalizeAll('مقهى الواحة', 'Café'))->toBe('مقهي واحه café');
});
