<?php

namespace App\Imports\Contracts;

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\InvalidImportLayoutException;
use App\Models\Marketplace;

/**
 * Reads the orders spreadsheet of one marketplace and converts it to the single internal format
 * ({@see ImportedOrder}). Spreadsheets must always be read in streaming mode.
 */
interface MarketplaceImporter
{
    /**
     * Determine whether this importer reads the spreadsheets of the given marketplace.
     */
    public function supports(Marketplace $marketplace): bool;

    /**
     * Read the header row (column titles) of the spreadsheet.
     *
     * @return list<string>
     *
     * @throws InvalidImportLayoutException when the spreadsheet has no header row.
     */
    public function readHeader(string $path): array;

    /**
     * Ensure the header holds every column the importer needs.
     *
     * @param  array<int, string>  $header
     *
     * @throws InvalidImportLayoutException when the layout is not recognized.
     */
    public function validateHeader(array $header): void;

    /**
     * Stream the spreadsheet rows, grouping the lines of the same order into one parsed row and
     * reporting invalid lines as parsed rows carrying the error message.
     *
     * @return iterable<int, ParsedRow>
     */
    public function parse(string $path): iterable;
}
