<?php

namespace App\Imports;

use App\Imports\Contracts\MarketplaceImporter;
use App\Imports\Exceptions\InvalidImportLayoutException;
use DateTimeInterface;
use Generator;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Base for the importers of xlsx spreadsheets: reads the first sheet in streaming mode (openspout),
 * one row at a time, exposing each line as a map of column title to text value.
 */
abstract class XlsxImporter implements MarketplaceImporter
{
    /**
     * Read the header row (column titles) of the first sheet.
     *
     * @return list<string>
     *
     * @throws InvalidImportLayoutException when the spreadsheet has no header row.
     */
    public function readHeader(string $path): array
    {
        foreach ($this->lines($path) as $cells) {
            return array_map(fn (?string $title): string => (string) $title, $cells);
        }

        throw InvalidImportLayoutException::emptySpreadsheet();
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
                $header = array_map(fn (?string $title): string => (string) $title, $cells);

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
