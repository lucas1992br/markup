<?php

namespace App\Imports;

use App\Imports\Contracts\MarketplaceImporter;
use App\Imports\Exceptions\InvalidImportedDataException;
use App\Imports\Exceptions\InvalidImportLayoutException;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Generator;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Base for the importers of xlsx spreadsheets: reads the first sheet in streaming mode (openspout),
 * one row at a time, exposing each line as a map of column title to text value. The header is the
 * first line accepted by {@see self::isHeaderLine()} (by default the first line); lines above it
 * (report preamble) are skipped.
 */
abstract class XlsxImporter implements MarketplaceImporter
{
    /**
     * Read the header row (column titles) of the first sheet; when no line is recognized as the
     * header, the first line is returned so the header validation reports the missing columns.
     *
     * @return list<string>
     *
     * @throws InvalidImportLayoutException when the spreadsheet has no header row.
     */
    public function readHeader(string $path): array
    {
        $firstLine = null;

        foreach ($this->lines($path) as $cells) {
            $firstLine ??= $cells;

            if ($this->isHeaderLine($cells)) {
                return $this->titles($cells);
            }
        }

        if ($firstLine === null) {
            throw InvalidImportLayoutException::emptySpreadsheet();
        }

        return $this->titles($firstLine);
    }

    /**
     * Determine whether the line holds the column titles. Lines before the header are skipped.
     *
     * @param  list<string|null>  $cells
     */
    protected function isHeaderLine(array $cells): bool
    {
        return true;
    }

    /**
     * Stream the data lines (header skipped, blank lines ignored) keyed by their 1-based line number,
     * each line mapping the column titles to the cell values as text.
     *
     * @return Generator<int, array<string, string|null>>
     */
    protected function rows(string $path): Generator
    {
        $header = null;

        foreach ($this->lines($path) as $lineNumber => $cells) {
            if ($header === null) {
                if ($this->isHeaderLine($cells)) {
                    $header = $this->titles($cells);
                }

                continue;
            }

            if (array_filter($cells, fn (?string $value): bool => $value !== null) === []) {
                continue;
            }

            $row = [];

            foreach ($header as $index => $title) {
                $row[$title] = $cells[$index] ?? null;
            }

            yield $lineNumber => $row;
        }
    }

    /**
     * Parse an amount in export (`1234.56`) or Brazilian (`1.234,56`, `R$ 1.234,56`) format into a
     * plain decimal string; a blank optional amount is zero. A single dot followed by exactly three
     * digits (`1.234`) is a thousands separator.
     *
     * @throws InvalidImportedDataException when the amount is missing (if required) or not numeric.
     */
    protected function parseAmount(?string $value, string $field, bool $required = false): string
    {
        if ($value === null) {
            if ($required) {
                throw new InvalidImportedDataException("Campo obrigatório vazio: {$field}.");
            }

            return '0';
        }

        $number = preg_replace('/^R\$|\s+/u', '', $value) ?? '';

        if (str_contains($number, ',')) {
            $number = str_replace(['.', ','], ['', '.'], $number);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $number) === 1) {
            $number = str_replace('.', '', $number);
        }

        if (preg_match('/^-?\d+(\.\d+)?$/', $number) !== 1) {
            throw new InvalidImportedDataException("Valor inválido em {$field}: \"{$value}\".");
        }

        return $number;
    }

    /**
     * Parse a `dd/mm/aaaa` date (optionally followed by the time) or an `aaaa-mm-dd` date
     * (optionally followed by the time).
     *
     * @throws InvalidImportedDataException when the date is missing or malformed.
     */
    protected function parseDate(?string $value, string $field): CarbonImmutable
    {
        foreach (['!d/m/Y H:i:s', '!d/m/Y H:i', '!d/m/Y', '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d'] as $format) {
            $date = $value === null ? false : rescue(
                fn () => CarbonImmutable::createFromFormat($format, $value),
                false,
                report: false,
            );

            if ($date instanceof CarbonImmutable && $date->format(ltrim($format, '!')) === $value) {
                return $date;
            }
        }

        throw new InvalidImportedDataException("Data inválida em {$field}: \"{$value}\".");
    }

    /**
     * Column titles of a header line.
     *
     * @param  list<string|null>  $cells
     * @return list<string>
     */
    private function titles(array $cells): array
    {
        return array_map(fn (?string $title): string => (string) $title, $cells);
    }

    /**
     * Stream the raw lines of the first sheet as lists of normalized cell values.
     *
     * @return Generator<int, list<string|null>>
     */
    private function lines(string $path): Generator
    {
        $reader = new Reader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $lineNumber => $row) {
                    yield $lineNumber => array_map($this->normalizeCell(...), array_values($row->toArray()));
                }

                break;
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Convert a cell value to trimmed text (dates as `Y-m-d`), or `null` when blank.
     */
    private function normalizeCell(mixed $value): ?string
    {
        $text = match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            is_scalar($value) => (string) $value,
            default => '',
        };

        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
