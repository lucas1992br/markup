<?php

namespace Tests\Fixtures\Imports;

use App\Imports\Fixture\FixtureImporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Builds spreadsheets in the layout read by {@see FixtureImporter} (internal columns, one item per line).
 */
final class FixtureSpreadsheet
{
    /**
     * Absolute path of a sample spreadsheet stored in `tests/fixtures/imports/fixture/`.
     */
    public static function path(string $fileName): string
    {
        return dirname(__DIR__, 2).'/fixtures/imports/fixture/'.$fileName;
    }

    /**
     * A line of a paid order with one item of 100,00, fees 10,00 and shipping 5,00.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function line(array $overrides = []): array
    {
        return [
            'order_code' => 'PED-1',
            'sold_at' => '2026-03-15',
            'status' => 'pago',
            'listing_code' => 'LST-1',
            'sku' => 'SKU-1',
            'variation' => '',
            'quantity' => '1',
            'unit_price' => '100.00',
            'fees' => '10.00',
            'seller_shipping' => '5.00',
            'other_discounts' => '0.00',
            'return_cost' => '0.00',
            ...$overrides,
        ];
    }

    /**
     * Write the lines (keyed by column) to an xlsx file, with the header taken from the first line.
     *
     * @param  list<array<string, string>>  $lines
     * @param  list<string>|null  $header
     */
    public static function write(array $lines, ?array $header = null, ?string $path = null): string
    {
        $header ??= array_keys($lines[0] ?? self::line());
        $path ??= tempnam(sys_get_temp_dir(), 'fixture-import-').'.xlsx';

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header));

        foreach ($lines as $line) {
            $writer->addRow(Row::fromValues(array_map(fn (string $column): string => $line[$column] ?? '', $header)));
        }

        $writer->close();

        return $path;
    }
}
