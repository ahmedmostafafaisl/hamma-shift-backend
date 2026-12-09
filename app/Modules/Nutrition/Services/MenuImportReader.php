<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Streams the rows of a menu import file (decision N11): `.xlsx` through openspout, `.csv` (UTF-8,
 * optional BOM) through fgetcsv. The first row is the header; rows are keyed by header name.
 */
final class MenuImportReader
{
    public const COLUMNS = [
        'external_ref', 'section_ar', 'section_en', 'name_ar', 'name_en', 'description_ar', 'description_en',
        'basis', 'serving_size', 'serving_unit', 'serving_label_ar', 'serving_label_en',
        'energy_kcal', 'protein_g', 'carbohydrate_g', 'sugars_g', 'fat_g', 'saturated_fat_g', 'fibre_g', 'sodium_mg',
        'allergens', 'may_contain', 'source', 'is_available',
    ];

    /**
     * @return Generator<int, array<string, string|null>> spreadsheet row number => values (header row is 1)
     */
    public function rows(string $path, string $extension): Generator
    {
        $raw = strtolower($extension) === 'xlsx' ? $this->xlsx($path) : $this->csv($path);
        $header = null;

        foreach ($raw as $number => $cells) {
            if ($header === null) {
                $header = array_map(fn (?string $name): string => strtolower(trim((string) $name)), $cells);

                continue;
            }

            if (array_filter($cells, fn (?string $v): bool => $v !== null && trim($v) !== '') === []) {
                continue;   // blank line
            }

            $row = [];

            foreach ($header as $i => $name) {
                if ($name !== '') {
                    $value = isset($cells[$i]) ? trim($cells[$i]) : null;
                    $row[$name] = $value === '' ? null : $value;
                }
            }

            yield $number => $row;
        }
    }

    /** @return list<string> header columns that the template requires but the file lacks */
    public function missingColumns(string $path, string $extension): array
    {
        $raw = strtolower($extension) === 'xlsx' ? $this->xlsx($path) : $this->csv($path);

        foreach ($raw as $cells) {
            $header = array_map(fn (?string $name): string => strtolower(trim((string) $name)), $cells);

            return array_values(array_diff(self::COLUMNS, $header));
        }

        return self::COLUMNS;
    }

    /** @return Generator<int, list<string|null>> */
    private function xlsx(string $path): Generator
    {
        $reader = new Reader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $number++;

                    yield $number => array_values(array_map(self::cell(...), $row->toArray()));
                }

                break;   // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    /** @return Generator<int, list<string|null>> */
    private function csv(string $path): Generator
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return;
        }

        try {
            $number = 0;

            while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $number++;

                if ($number === 1 && isset($cells[0])) {
                    $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                }

                yield $number => array_values(array_map(fn (mixed $v): ?string => $v === null ? null : (string) $v, $cells));
            }
        } finally {
            fclose($handle);
        }
    }

    private static function cell(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_string($value) => (string) $value,
            is_float($value) => rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.'),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_array($value) => implode('', array_map(fn (mixed $run): string => $run instanceof TextRun ? $run->text : '', $value)),
            default => null,
        };
    }
}
