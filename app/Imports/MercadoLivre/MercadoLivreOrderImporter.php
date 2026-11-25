<?php

namespace App\Imports\MercadoLivre;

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
 * Reads the Mercado Livre sales report exported from Mercado Pago ("Atividades", sheet
 * `export-activities`): one line per payment of a sale, so a sale may span several lines — split
 * payments, payment attempts that were rejected or cancelled before an approved one, or several
 * listings of the same sale. Lines are grouped by `order_id` across the whole spreadsheet (they are
 * not necessarily adjacent) and each group becomes one {@see ImportedOrder}.
 *
 * Column mapping (spreadsheet column → internal field):
 *
 * | Spreadsheet column                                           | Internal field                                     |
 * |--------------------------------------------------------------|----------------------------------------------------|
 * | Número da venda no Mercado Livre (order_id)                  | `orderCode` (groups the lines of the sale)         |
 * | Data da compra (date_created)                                | `soldAt` (earliest line of the sale)               |
 * | Status da operação (status)                                  | `statusSlug`, together with the shipment status    |
 * | Status do envio (shipment_status)                            | `statusSlug`, together with the payment status     |
 * | Valor do produto (transaction_amount)                        | item `unitPrice`; order `grossAmount` is its sum   |
 * | Frete (shipping_cost)                                        | `sellerShipping` (absolute value)                  |
 * | Desconto para a sua contraparte (coupon_fee)                 | `otherDiscounts` (absolute value)                  |
 * | Valor total recebido (net_received_amount)                   | `expectedNetAmount` (sum of the paid lines)        |
 * | Tarifa do Mercado Pago (mercadopago_fee)                     | part of `fees` (see below)                         |
 * | Tarifa pelo uso da plataforma de terceiros (marketplace_fee) | part of `fees` (see below)                         |
 * | Data de liberação do dinheiro (date_released)                | `expectedPayoutDate` (latest paid line)            |
 * | Código do produto (item_id)                                  | item `listingCode`                                 |
 * | SKU do produto (seller_custom_field)                         | item `sku` (`null` when blank)                     |
 *
 * Rules and assumptions of this layout:
 *
 * - `fees` = gross − net − seller shipping − discounts (never below zero): the report usually leaves
 *   the fee columns at zero and only shows the commission and fixed fee as the gap between the
 *   product amount and the net received; when the fee columns are filled they are already in that gap.
 * - "Custos de parcelamento (financing_fee)" is ignored: it does not reduce the net received by the seller.
 * - Paid lines are the ones with payment status `approved`, `in_mediation`, `refunded` or
 *   `charged_back`; `rejected` and `cancelled` lines are failed payment attempts and only count when
 *   the sale has no paid line at all (the sale is then `cancelado`, with the amount of its first
 *   attempt and zero fees, shipping, discounts and net).
 * - Status: a paid sale follows the shipment (`delivered` → `entregue`; `shipped`/`not_delivered` →
 *   `enviado`; `cancelled` → `cancelado`; blank, `pending`, `handling`, `ready_to_ship` → `pago`).
 *   A refunded or charged back sale is `devolvido` when it was shipped (`shipped`, `delivered`,
 *   `not_delivered`) and `cancelado` otherwise. Any other status rejects every line of the sale.
 * - The report has no quantity nor variation: each listing of the sale is one item with quantity 1,
 *   no variation and unit price equal to the sum of its paid lines (extra payments of the same
 *   listing, such as a shipping complement, are added to it).
 * - The report has no return cost: `returnCost` is always zero.
 * - Amounts are read both as `1234.56` (export format) and in Brazilian format (`1.234,56`,
 *   `R$ 1.234,56`); a single dot followed by exactly three digits (`1.234`) is a thousands separator.
 *   Dates are read as `dd/mm/aaaa` (with or without time) or `aaaa-mm-dd`.
 */
class MercadoLivreOrderImporter extends XlsxImporter
{
    public const string ORDER_CODE = 'Número da venda no Mercado Livre (order_id)';

    public const string SOLD_AT = 'Data da compra (date_created)';

    public const string PAYOUT_DATE = 'Data de liberação do dinheiro (date_released)';

    public const string PAYMENT_STATUS = 'Status da operação (status)';

    public const string SHIPMENT_STATUS = 'Status do envio (shipment_status)';

    public const string LISTING_CODE = 'Código do produto (item_id)';

    public const string SKU = 'SKU do produto (seller_custom_field)';

    public const string AMOUNT = 'Valor do produto (transaction_amount)';

    public const string MERCADO_PAGO_FEE = 'Tarifa do Mercado Pago (mercadopago_fee)';

    public const string MARKETPLACE_FEE = 'Tarifa pelo uso da plataforma de terceiros (marketplace_fee)';

    public const string SHIPPING = 'Frete (shipping_cost)';

    public const string DISCOUNT = 'Desconto para a sua contraparte (coupon_fee)';

    public const string NET_AMOUNT = 'Valor total recebido (net_received_amount)';

    /**
     * Columns the spreadsheet must have (also the values kept in `import_errors.row_data`).
     *
     * @var list<string>
     */
    public const array REQUIRED_COLUMNS = [
        self::ORDER_CODE,
        self::SOLD_AT,
        self::PAYOUT_DATE,
        self::PAYMENT_STATUS,
        self::SHIPMENT_STATUS,
        self::LISTING_CODE,
        self::SKU,
        self::AMOUNT,
        self::MERCADO_PAGO_FEE,
        self::MARKETPLACE_FEE,
        self::SHIPPING,
        self::DISCOUNT,
        self::NET_AMOUNT,
    ];

    /**
     * Payment statuses whose money reached the seller (even if later refunded).
     *
     * @var list<string>
     */
    private const array PAID_STATUSES = ['approved', 'in_mediation', 'refunded', 'charged_back'];

    /**
     * Payment statuses of a paid sale that was later reversed.
     *
     * @var list<string>
     */
    private const array REVERSED_STATUSES = ['refunded', 'charged_back'];

    /**
     * Payment statuses of a failed payment attempt.
     *
     * @var list<string>
     */
    private const array FAILED_STATUSES = ['rejected', 'cancelled'];

    /**
     * Order status of a paid (not reversed) sale by shipment status.
     *
     * @var array<string, string>
     */
    private const array PAID_STATUS_BY_SHIPMENT = [
        '' => OrderStatus::PAID,
        'pending' => OrderStatus::PAID,
        'handling' => OrderStatus::PAID,
        'ready_to_ship' => OrderStatus::PAID,
        'shipped' => OrderStatus::SHIPPED,
        'not_delivered' => OrderStatus::SHIPPED,
        'delivered' => OrderStatus::DELIVERED,
        'cancelled' => OrderStatus::CANCELED,
    ];

    /**
     * Shipment statuses meaning the goods left the seller.
     *
     * @var list<string>
     */
    private const array SHIPPED_STATUSES = ['shipped', 'delivered', 'not_delivered'];

    public function supports(Marketplace $marketplace): bool
    {
        return $marketplace->slug === Marketplace::MERCADO_LIVRE;
    }

    public function validateHeader(array $header): void
    {
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, array_map('trim', $header)));

        if ($missing !== []) {
            throw InvalidImportLayoutException::missingColumns($missing);
        }
    }

    /**
     * Read every line, grouping the lines of each sale (kept in the order of their first line), then
     * yield one parsed row per sale.
     *
     * @return Generator<int, ParsedRow>
     */
    public function parse(string $path): Generator
    {
        /** @var array<string, non-empty-array<int, array<string, string|null>>> $sales */
        $sales = [];

        foreach ($this->rows($path) as $lineNumber => $row) {
            $row = array_intersect_key($row, array_flip(self::REQUIRED_COLUMNS));
            $orderCode = $row[self::ORDER_CODE] ?? null;

            if ($orderCode === null) {
                yield ParsedRow::error($lineNumber, 'Campo obrigatório vazio: código do pedido.', $row);

                continue;
            }

            $sales[$orderCode][$lineNumber] = $row;
        }

        foreach ($sales as $orderCode => $lines) {
            yield from $this->parseSale((string) $orderCode, $lines);
        }
    }

    /**
     * Turn the lines of one sale into a parsed order, or reject every line when one is invalid.
     *
     * @param  non-empty-array<int, array<string, string|null>>  $rows
     * @return Generator<int, ParsedRow>
     */
    private function parseSale(string $orderCode, array $rows): Generator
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

        if ($errors === []) {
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
     * Validate and normalize one payment line.
     *
     * @param  array<string, string|null>  $row
     * @return array{paymentStatus: string, shipmentStatus: string, soldAt: CarbonImmutable, payoutDate: CarbonImmutable|null, listingCode: string, sku: string|null, amount: string, shipping: string, discount: string, netAmount: string}
     *
     * @throws InvalidImportedDataException when a value cannot be imported.
     */
    private function parseLine(array $row): array
    {
        $paymentStatus = strtolower((string) $row[self::PAYMENT_STATUS]);
        $shipmentStatus = strtolower((string) $row[self::SHIPMENT_STATUS]);

        if (! in_array($paymentStatus, [...self::PAID_STATUSES, ...self::FAILED_STATUSES], true)) {
            throw new InvalidImportedDataException("Status de pedido desconhecido: \"{$row[self::PAYMENT_STATUS]}\".");
        }

        if (! array_key_exists($shipmentStatus, self::PAID_STATUS_BY_SHIPMENT)) {
            throw new InvalidImportedDataException("Status de envio desconhecido: \"{$row[self::SHIPMENT_STATUS]}\".");
        }

        $this->amount($row[self::MERCADO_PAGO_FEE], 'tarifa do Mercado Pago');
        $this->amount($row[self::MARKETPLACE_FEE], 'tarifa da plataforma');

        return [
            'paymentStatus' => $paymentStatus,
            'shipmentStatus' => $shipmentStatus,
            'soldAt' => $this->date($row[self::SOLD_AT], 'data da compra'),
            'payoutDate' => $row[self::PAYOUT_DATE] === null ? null : $this->date($row[self::PAYOUT_DATE], 'data de liberação do dinheiro'),
            'listingCode' => (string) $row[self::LISTING_CODE],
            'sku' => $row[self::SKU],
            'amount' => $this->amount($row[self::AMOUNT], 'valor do produto', required: true),
            'shipping' => ltrim(Decimal::money($this->amount($row[self::SHIPPING], 'frete')), '-'),
            'discount' => ltrim(Decimal::money($this->amount($row[self::DISCOUNT], 'desconto')), '-'),
            'netAmount' => $this->amount($row[self::NET_AMOUNT], 'valor total recebido'),
        ];
    }

    /**
     * Build the order of a sale from its valid lines.
     *
     * @param  non-empty-array<int, array{paymentStatus: string, shipmentStatus: string, soldAt: CarbonImmutable, payoutDate: CarbonImmutable|null, listingCode: string, sku: string|null, amount: string, shipping: string, discount: string, netAmount: string}>  $lines
     *
     * @throws InvalidImportedDataException when the order cannot be imported.
     */
    private function order(string $orderCode, array $lines): ImportedOrder
    {
        $paidLines = array_values(array_filter(
            $lines,
            fn (array $line): bool => in_array($line['paymentStatus'], self::PAID_STATUSES, true),
        ));

        if ($paidLines === []) {
            $firstAttempt = $lines[array_key_first($lines)];

            return new ImportedOrder(
                orderCode: $orderCode,
                soldAt: $this->earliestSoldAt($lines),
                statusSlug: OrderStatus::CANCELED,
                items: $this->items([$firstAttempt]),
                expectedNetAmount: '0',
            );
        }

        $gross = Decimal::add(...array_column($paidLines, 'amount'));
        $shipping = Decimal::add(...array_column($paidLines, 'shipping'));
        $discount = Decimal::add(...array_column($paidLines, 'discount'));
        $net = Decimal::add(...array_column($paidLines, 'netAmount'));
        $fees = $gross->sub($net)->sub($shipping)->sub($discount);
        $payoutDates = array_filter(array_column($paidLines, 'payoutDate'));

        return new ImportedOrder(
            orderCode: $orderCode,
            soldAt: $this->earliestSoldAt($paidLines),
            statusSlug: $this->status($paidLines),
            items: $this->items($paidLines),
            fees: Decimal::money(Decimal::isNegative($fees) ? '0' : $fees),
            sellerShipping: Decimal::money($shipping),
            otherDiscounts: Decimal::money($discount),
            expectedNetAmount: Decimal::money($net),
            expectedPayoutDate: $payoutDates === [] ? null : max($payoutDates),
        );
    }

    /**
     * Order status of a paid sale: a payment still standing follows the shipment; a sale whose
     * payments were all reversed is `devolvido` when shipped, `cancelado` otherwise.
     *
     * @param  non-empty-list<array{paymentStatus: string, shipmentStatus: string}>  $paidLines
     */
    private function status(array $paidLines): string
    {
        foreach ($paidLines as $line) {
            if (! in_array($line['paymentStatus'], self::REVERSED_STATUSES, true)) {
                return self::PAID_STATUS_BY_SHIPMENT[$line['shipmentStatus']];
            }
        }

        foreach ($paidLines as $line) {
            if (in_array($line['shipmentStatus'], self::SHIPPED_STATUSES, true)) {
                return OrderStatus::RETURNED;
            }
        }

        return OrderStatus::CANCELED;
    }

    /**
     * One item per listing (and SKU) of the sale, quantity 1, unit price summing its lines.
     *
     * @param  array<int, array{listingCode: string, sku: string|null, amount: string}>  $lines
     * @return list<ImportedOrderItem>
     *
     * @throws InvalidImportedDataException when an item cannot be imported.
     */
    private function items(array $lines): array
    {
        $amountsByListing = [];

        foreach ($lines as $line) {
            $key = $line['listingCode']."\0".$line['sku'];
            $amountsByListing[$key] ??= ['listingCode' => $line['listingCode'], 'sku' => $line['sku'], 'amounts' => []];
            $amountsByListing[$key]['amounts'][] = $line['amount'];
        }

        return array_values(array_map(
            fn (array $listing): ImportedOrderItem => new ImportedOrderItem(
                listingCode: $listing['listingCode'],
                quantity: 1,
                unitPrice: Decimal::money(Decimal::add(...$listing['amounts'])),
                sku: $listing['sku'],
            ),
            $amountsByListing,
        ));
    }

    /**
     * @param  array<int, array{soldAt: CarbonImmutable}>  $lines
     */
    private function earliestSoldAt(array $lines): CarbonImmutable
    {
        return min(array_column($lines, 'soldAt'));
    }

    /**
     * Parse an amount in export (`1234.56`) or Brazilian (`1.234,56`, `R$ 1.234,56`) format into a
     * plain decimal string; a blank optional amount is zero.
     *
     * @throws InvalidImportedDataException when the amount is missing (if required) or not numeric.
     */
    private function amount(?string $value, string $field, bool $required = false): string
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
     * Parse a `dd/mm/aaaa` date (optionally followed by the time) or an `aaaa-mm-dd` date.
     *
     * @throws InvalidImportedDataException when the date is missing or malformed.
     */
    private function date(?string $value, string $field): CarbonImmutable
    {
        foreach (['!d/m/Y H:i:s', '!d/m/Y H:i', '!d/m/Y', '!Y-m-d H:i:s', '!Y-m-d'] as $format) {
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
}
