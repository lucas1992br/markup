<?php

namespace App\Imports\Fixture;

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ImportedOrderItem;
use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\InvalidImportedDataException;
use App\Imports\Exceptions\InvalidImportLayoutException;
use App\Imports\XlsxImporter;
use App\Models\Marketplace;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Test-only importer reading a simple spreadsheet whose columns are the internal fields, one item
 * per line; consecutive lines with the same `order_code` form one order, whose order-level values
 * come from its first line. Registered only while running the test suite.
 */
class FixtureImporter extends XlsxImporter
{
    /**
     * Columns the spreadsheet must have.
     *
     * @var list<string>
     */
    public const array REQUIRED_COLUMNS = [
        'order_code',
        'sold_at',
        'status',
        'listing_code',
        'sku',
        'variation',
        'quantity',
        'unit_price',
        'fees',
        'seller_shipping',
        'other_discounts',
        'return_cost',
    ];

    /**
     * @param  list<string>  $marketplaceSlugs  Marketplaces whose spreadsheets this importer reads.
     */
    public function __construct(
        private readonly array $marketplaceSlugs = [Marketplace::MERCADO_LIVRE, Marketplace::SHOPEE, Marketplace::TIKTOK_SHOP],
    ) {}

    public function supports(Marketplace $marketplace): bool
    {
        return in_array($marketplace->slug, $this->marketplaceSlugs, true);
    }

    public function validateHeader(array $header): void
    {
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, array_map('trim', $header)));

        if ($missing !== []) {
            throw InvalidImportLayoutException::missingColumns($missing);
        }
    }

    /**
     * @return Generator<int, ParsedRow>
     */
    public function parse(string $path): Generator
    {
        /** @var array<int, array{row: array<string, string|null>, item: ImportedOrderItem|null, error: string|null}> $group */
        $group = [];
        $groupCode = null;

        foreach ($this->rows($path) as $lineNumber => $row) {
            $orderCode = $row['order_code'] ?? null;

            if ($orderCode === null) {
                yield ParsedRow::error($lineNumber, 'Campo obrigatório vazio: código do pedido.', $row);

                continue;
            }

            if ($group !== [] && $orderCode !== $groupCode) {
                yield from $this->flush($group);
                $group = [];
            }

            $groupCode = $orderCode;
            $group[$lineNumber] = $this->parseLine($row);
        }

        if ($group !== []) {
            yield from $this->flush($group);
        }
    }

    /**
     * Validate one line, building its item (and checking the order-level values it carries).
     *
     * @param  array<string, string|null>  $row
     * @return array{row: array<string, string|null>, item: ImportedOrderItem|null, error: string|null}
     */
    private function parseLine(array $row): array
    {
        try {
            $item = new ImportedOrderItem(
                listingCode: (string) $row['listing_code'],
                quantity: $this->quantity($row['quantity']),
                unitPrice: (string) $row['unit_price'],
                sku: $row['sku'],
                variation: $row['variation'],
            );

            $this->order($row, [$item]);

            return ['row' => $row, 'item' => $item, 'error' => null];
        } catch (InvalidImportedDataException $exception) {
            return ['row' => $row, 'item' => null, 'error' => $exception->getMessage()];
        }
    }

    /**
     * Turn the lines of one order into a parsed order, or reject every line when one is invalid.
     *
     * @param  non-empty-array<int, array{row: array<string, string|null>, item: ImportedOrderItem|null, error: string|null}>  $group
     * @return Generator<int, ParsedRow>
     */
    private function flush(array $group): Generator
    {
        $invalidLines = array_keys(array_filter($group, fn (array $line): bool => $line['error'] !== null));
        $firstLine = array_key_first($group);
        $firstRow = $group[$firstLine]['row'];

        if ($invalidLines !== []) {
            foreach ($group as $lineNumber => $line) {
                yield ParsedRow::error(
                    $lineNumber,
                    $line['error'] ?? "Pedido {$firstRow['order_code']} ignorado: a linha {$invalidLines[0]} do pedido é inválida.",
                    $line['row'],
                );
            }

            return;
        }

        $items = array_map(fn (array $line): ImportedOrderItem => $line['item'], array_values($group));

        yield ParsedRow::order($firstLine, $this->order($firstRow, $items), $firstRow, count($group));
    }

    /**
     * Build the order from the order-level columns of the given line.
     *
     * @param  array<string, string|null>  $row
     * @param  list<ImportedOrderItem>  $items
     *
     * @throws InvalidImportedDataException when a value is invalid.
     */
    private function order(array $row, array $items): ImportedOrder
    {
        return new ImportedOrder(
            orderCode: (string) $row['order_code'],
            soldAt: $this->date($row['sold_at'], 'data da venda'),
            statusSlug: (string) $row['status'],
            items: $items,
            fees: $row['fees'] ?? '0',
            sellerShipping: $row['seller_shipping'] ?? '0',
            otherDiscounts: $row['other_discounts'] ?? '0',
            returnCost: $row['return_cost'] ?? '0',
            expectedNetAmount: $row['expected_net_amount'] ?? null,
            expectedPayoutDate: ($row['expected_payout_date'] ?? null) === null
                ? null
                : $this->date($row['expected_payout_date'], 'previsão de repasse'),
        );
    }

    /**
     * @throws InvalidImportedDataException when the value is not a positive integer.
     */
    private function quantity(?string $value): int
    {
        if ($value === null || ! ctype_digit($value)) {
            throw new InvalidImportedDataException('Quantidade inválida: "'.$value.'".');
        }

        return (int) $value;
    }

    /**
     * Parse a `Y-m-d` (or `d/m/Y`) date.
     *
     * @throws InvalidImportedDataException when the date is missing or malformed.
     */
    private function date(?string $value, string $field): CarbonImmutable
    {
        foreach (['!Y-m-d', '!d/m/Y'] as $format) {
            $date = $value === null ? false : CarbonImmutable::createFromFormat($format, $value);

            if ($date !== false && $date !== null && $date->format(ltrim($format, '!')) === $value) {
                return $date;
            }
        }

        throw new InvalidImportedDataException("Data inválida em {$field}: \"{$value}\".");
    }
}
