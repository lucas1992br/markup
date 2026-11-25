<?php

namespace App\Imports\Data;

/**
 * Result of parsing one order of the spreadsheet: either the order in the internal format or the
 * message explaining why the line was rejected, so the import can log the error and go on.
 */
final readonly class ParsedRow
{
    /**
     * @param  int  $rowNumber  Spreadsheet line (1-based, header included) where the order starts.
     * @param  array<string, string|null>  $rowData  Raw values of that line, keyed by column title.
     * @param  int  $lineCount  How many spreadsheet lines the parsed row stands for (one per item).
     */
    private function __construct(
        public int $rowNumber,
        public ?ImportedOrder $order,
        public ?string $error,
        public array $rowData,
        public int $lineCount,
    ) {}

    /**
     * A successfully parsed order spanning `$lineCount` lines from `$rowNumber`.
     *
     * @param  array<string, string|null>  $rowData
     */
    public static function order(int $rowNumber, ImportedOrder $order, array $rowData = [], int $lineCount = 1): self
    {
        return new self($rowNumber, $order, null, $rowData, max(1, $lineCount));
    }

    /**
     * A rejected line with the reason.
     *
     * @param  array<string, string|null>  $rowData
     */
    public static function error(int $rowNumber, string $message, array $rowData = []): self
    {
        return new self($rowNumber, null, $message, $rowData, 1);
    }

    /**
     * Determine whether the line was rejected.
     */
    public function failed(): bool
    {
        return $this->order === null;
    }
}
