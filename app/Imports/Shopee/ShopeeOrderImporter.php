<?php

namespace App\Imports\Shopee;

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ImportedOrderItem;
use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\InvalidImportedDataException;
use App\Imports\Exceptions\InvalidImportLayoutException;
use App\Imports\XlsxImporter;
use App\Models\Marketplace;
use App\Models\OrderStatus;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Reads the Shopee transaction report ("Minha Carteira" → "Transaction Report"): a preamble (account,
 * period and summary) followed by the "Detalhes da transação" table, one line per wallet movement —
 * the income of an order, an adjustment (refund debit, tax debit, logistics compensation) or a
 * withdrawal. The header is the line whose first cell is `Data`; lines above it are skipped.
 * Order lines are grouped by `ID do pedido` across the whole spreadsheet (they are not necessarily
 * adjacent) and each group becomes one {@see ImportedOrder}.
 *
 * Column mapping (spreadsheet column → internal field):
 *
 * | Spreadsheet column          | Internal field                                                     |
 * |-----------------------------|--------------------------------------------------------------------|
 * | ID do pedido                | `orderCode` (groups the lines of the order); item `listingCode`    |
 * | Data                        | `expectedPayoutDate` (latest line); `soldAt` fallback (earliest)   |
 * | Tipo de transação           | kind of line (income, adjustment or withdrawal)                    |
 * | Descrição                   | refund detection (adjustment debits mentioning "reembolso")        |
 * | Direção do dinheiro         | `Entrada` adds to `grossAmount`, `Saída` to `otherDiscounts`       |
 * | Valor                       | amount of the line; `expectedNetAmount` is the signed sum          |
 * | Status                      | must be `Transação completa`                                       |
 *
 * "Balança após as transações" and "Valor a Ser Ajustado" are wallet data and are ignored.
 *
 * Rules and assumptions of this layout:
 *
 * - The report only carries the money credited to the seller, already net of the Shopee commission
 *   and fees: `grossAmount` is the sum of the incoming lines (`Entrada`) of the order, `fees` and
 *   `sellerShipping` are zero, `otherDiscounts` is the sum of the outgoing lines (`Saída`, such as
 *   refund or DIFAL debits) and `expectedNetAmount` = gross − other discounts (the signed sum of the
 *   lines, negative when the order only has debits in the period).
 * - `soldAt` comes from the order ID, whose first six digits are the order date (`aammdd`, e.g.
 *   `261008…` → 2026-10-08); when they are not a valid date (or a date after the first movement),
 *   the earliest line date is used.
 * - Status: an order with a refund debit (`Saída` mentioning "reembolso") is `devolvido`; any other
 *   order is `entregue` (Shopee only releases the income after the delivery).
 * - Withdrawals (`Saques`) are wallet movements, not orders, and are skipped. Transaction types other
 *   than `Renda do pedido`, `Ajuste` and `Saques`, statuses other than `Transação completa` and
 *   directions other than `Entrada`/`Saída` reject every line of the order.
 * - The report has no product data (listing, SKU, variation nor quantity): each order is one item with
 *   quantity 1, the order ID as listing code (left as an unlinked SKU until linked to a product), no
 *   SKU nor variation, and unit price equal to the order gross amount.
 * - The report has no return cost: `returnCost` is always zero.
 * - Amounts are read both as `1234.56` (export format) and in Brazilian format (`1.234,56`,
 *   `R$ 1.234,56`). Dates are read as `aaaa-mm-dd` or `dd/mm/aaaa`, with or without time.
 */
class ShopeeOrderImporter extends XlsxImporter
{
    public const string DATE = 'Data';

    public const string TRANSACTION_TYPE = 'Tipo de transação';

    public const string DESCRIPTION = 'Descrição';

    public const string ORDER_CODE = 'ID do pedido';

    public const string DIRECTION = 'Direção do dinheiro';

    public const string AMOUNT = 'Valor';

    public const string STATUS = 'Status';

    /**
     * Columns the spreadsheet must have (also the values kept in `import_errors.row_data`).
     *
     * @var list<string>
     */
    public const array REQUIRED_COLUMNS = [
        self::DATE,
        self::TRANSACTION_TYPE,
        self::DESCRIPTION,
        self::ORDER_CODE,
        self::DIRECTION,
        self::AMOUNT,
        self::STATUS,
    ];

    public const string TYPE_ORDER_INCOME = 'renda do pedido';

    public const string TYPE_ADJUSTMENT = 'ajuste';

    public const string TYPE_WITHDRAWAL = 'saques';

    /**
     * Transaction types that belong to an order.
     *
     * @var list<string>
     */
    private const array ORDER_TYPES = [self::TYPE_ORDER_INCOME, self::TYPE_ADJUSTMENT];

    /**
     * Transaction statuses accepted for import.
     *
     * @var list<string>
     */
    private const array COMPLETED_STATUSES = ['transação completa'];

    private const string INCOMING = 'entrada';

    private const string OUTGOING = 'saída';

    public function supports(Marketplace $marketplace): bool
    {
        return $marketplace->slug === Marketplace::SHOPEE;
    }

    public function validateHeader(array $header): void
    {
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, array_map('trim', $header)));

        if ($missing !== []) {
            throw InvalidImportLayoutException::missingColumns($missing);
        }
    }

    /**
     * The transaction table header starts with the `Data` column.
     *
     * @param  list<string|null>  $cells
     */
    protected function isHeaderLine(array $cells): bool
    {
        return ($cells[0] ?? null) === self::DATE;
    }

    /**
     * Read every line, skipping withdrawals and grouping the lines of each order (kept in the order
     * of their first line), then yield one parsed row per order.
     *
     * @return Generator<int, ParsedRow>
     */
    public function parse(string $path): Generator
    {
        /** @var array<string, non-empty-array<int, array<string, string|null>>> $orders */
        $orders = [];

        foreach ($this->rows($path) as $lineNumber => $row) {
            $row = array_intersect_key($row, array_flip(self::REQUIRED_COLUMNS));

            if (mb_strtolower((string) $row[self::TRANSACTION_TYPE]) === self::TYPE_WITHDRAWAL) {
                continue;
            }

            $orderCode = $row[self::ORDER_CODE] ?? null;

            if ($orderCode === null || $orderCode === '-') {
                yield ParsedRow::error($lineNumber, 'Campo obrigatório vazio: código do pedido.', $row);

                continue;
            }

            $orders[$orderCode][$lineNumber] = $row;
        }

        foreach ($orders as $orderCode => $lines) {
            yield from $this->parseOrder((string) $orderCode, $lines);
        }
    }

    /**
     * Turn the lines of one order into a parsed order, or reject every line when one is invalid.
     *
     * @param  non-empty-array<int, array<string, string|null>>  $rows
     * @return Generator<int, ParsedRow>
     */
    private function parseOrder(string $orderCode, array $rows): Generator
    {
        $lines = [];
        $errors = [];

        foreach ($rows as $lineNumber => $row) {
            try {
                $lines[$lineNumber] = $this->parseLine($row);
            } catch (InvalidImportedDataException $exception) {
                $errors[$lineNumber] = $exception->getMessage();
            }
        }

        if ($errors === [] && $lines !== []) {
            try {
                $firstLine = array_key_first($rows);

                yield ParsedRow::order($firstLine, $this->order($orderCode, $lines), $rows[$firstLine], count($rows));

                return;
            } catch (InvalidImportedDataException $exception) {
                $errors = array_fill_keys(array_keys($rows), $exception->getMessage());
            }
        }

        $firstInvalidLine = array_key_first($errors);

        foreach ($rows as $lineNumber => $row) {
            yield ParsedRow::error(
                $lineNumber,
                $errors[$lineNumber] ?? "Pedido {$orderCode} ignorado: a linha {$firstInvalidLine} do pedido é inválida.",
                $row,
            );
        }
    }

    /**
     * Validate and normalize one order line.
     *
     * @param  array<string, string|null>  $row
     * @return array{date: CarbonImmutable, incoming: bool, amount: string, isRefund: bool}
     *
     * @throws InvalidImportedDataException when a value cannot be imported.
     */
    private function parseLine(array $row): array
    {
        $type = mb_strtolower((string) $row[self::TRANSACTION_TYPE]);
        $status = mb_strtolower((string) $row[self::STATUS]);
        $direction = mb_strtolower((string) $row[self::DIRECTION]);

        if (! in_array($type, self::ORDER_TYPES, true)) {
            throw new InvalidImportedDataException("Tipo de transação desconhecido: \"{$row[self::TRANSACTION_TYPE]}\".");
        }

        if (! in_array($status, self::COMPLETED_STATUSES, true)) {
            throw new InvalidImportedDataException("Status de pedido desconhecido: \"{$row[self::STATUS]}\".");
        }

        if (! in_array($direction, [self::INCOMING, self::OUTGOING], true)) {
            throw new InvalidImportedDataException("Direção do dinheiro desconhecida: \"{$row[self::DIRECTION]}\".");
        }

        $incoming = $direction === self::INCOMING;

        return [
            'date' => $this->parseDate($row[self::DATE], 'data'),
            'incoming' => $incoming,
            'amount' => ltrim(Decimal::money($this->parseAmount($row[self::AMOUNT], 'valor', required: true)), '-'),
            'isRefund' => ! $incoming && str_contains(mb_strtolower((string) $row[self::DESCRIPTION]), 'reembolso'),
        ];
    }

    /**
     * Build the order from its valid lines.
     *
     * @param  non-empty-array<int, array{date: CarbonImmutable, incoming: bool, amount: string, isRefund: bool}>  $lines
     *
     * @throws InvalidImportedDataException when the order cannot be imported.
     */
    private function order(string $orderCode, array $lines): ImportedOrder
    {
        $incomingAmounts = array_column(array_filter($lines, fn (array $line): bool => $line['incoming']), 'amount');
        $outgoingAmounts = array_column(array_filter($lines, fn (array $line): bool => ! $line['incoming']), 'amount');
        $gross = Decimal::money(Decimal::add('0', ...$incomingAmounts));
        $debits = Decimal::money(Decimal::add('0', ...$outgoingAmounts));
        $dates = array_column($lines, 'date');
        $isRefunded = array_filter(array_column($lines, 'isRefund')) !== [];

        return new ImportedOrder(
            orderCode: $orderCode,
            soldAt: $this->soldAt($orderCode, min($dates)),
            statusSlug: $isRefunded ? OrderStatus::RETURNED : OrderStatus::DELIVERED,
            items: [new ImportedOrderItem(listingCode: $orderCode, quantity: 1, unitPrice: $gross)],
            otherDiscounts: $debits,
            expectedNetAmount: Decimal::money(Decimal::sub($gross, $debits)),
            expectedPayoutDate: max($dates),
        );
    }

    /**
     * Order date encoded in the first six digits of the order ID (`aammdd`), or the date of the first
     * movement when the ID does not start with a valid date not after it.
     */
    private function soldAt(string $orderCode, CarbonImmutable $firstMovement): CarbonImmutable
    {
        $prefix = substr($orderCode, 0, 6);

        if (preg_match('/^\d{6}$/', $prefix) === 1) {
            $date = CarbonImmutable::createFromFormat('!ymd', $prefix);

            if ($date instanceof CarbonImmutable && $date->format('ymd') === $prefix && $date->lessThanOrEqualTo($firstMovement)) {
                return $date;
            }
        }

        return $firstMovement;
    }
}
