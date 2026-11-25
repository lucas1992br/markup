<?php

namespace App\Imports\Data;

use App\Imports\Exceptions\InvalidImportedDataException;
use App\Models\OrderStatus;
use App\Support\Decimal;
use Carbon\CarbonImmutable;

/**
 * An order read from a marketplace spreadsheet, in the single internal format (doc/projeto.md §2.3):
 * every `orders` field the spreadsheets can inform, amounts as 2-place decimal strings, dates as
 * `CarbonImmutable` and the status as an `order_statuses` slug.
 *
 * The order gross amount is always the sum of its items; the expected net amount defaults to
 * `gross − fees − seller_shipping − other_discounts` when the marketplace does not inform it.
 */
final readonly class ImportedOrder
{
    public string $orderCode;

    public CarbonImmutable $soldAt;

    /**
     * Slug of the `order_statuses` record (pago, enviado, entregue, cancelado, devolvido).
     */
    public string $statusSlug;

    /**
     * @var list<ImportedOrderItem>
     */
    public array $items;

    public string $grossAmount;

    /**
     * Commission plus fixed fee charged by the marketplace.
     */
    public string $fees;

    public string $sellerShipping;

    public string $otherDiscounts;

    public string $expectedNetAmount;

    public string $returnCost;

    public ?CarbonImmutable $expectedPayoutDate;

    /**
     * Amount actually paid out (Etapa 2); `null` in orders spreadsheets.
     */
    public ?string $receivedNetAmount;

    /**
     * Payout date (Etapa 2); `null` in orders spreadsheets.
     */
    public ?CarbonImmutable $payoutDate;

    /**
     * @param  iterable<int, ImportedOrderItem>  $items
     *
     * @throws InvalidImportedDataException when a field cannot be imported.
     */
    public function __construct(
        string $orderCode,
        CarbonImmutable $soldAt,
        string $statusSlug,
        iterable $items,
        string|int $fees = '0',
        string|int $sellerShipping = '0',
        string|int $otherDiscounts = '0',
        string|int $returnCost = '0',
        string|int|null $expectedNetAmount = null,
        ?CarbonImmutable $expectedPayoutDate = null,
        string|int|null $receivedNetAmount = null,
        ?CarbonImmutable $payoutDate = null,
    ) {
        $statusSlug = trim($statusSlug);

        if (! in_array($statusSlug, OrderStatus::SLUGS, true)) {
            throw new InvalidImportedDataException("Status de pedido desconhecido: \"{$statusSlug}\".");
        }

        $items = array_values(is_array($items) ? $items : iterator_to_array($items, false));

        if ($items === []) {
            throw new InvalidImportedDataException('Pedido sem itens.');
        }

        $this->orderCode = ImportedValue::requiredText($orderCode, 'código do pedido');
        $this->soldAt = $soldAt->startOfDay();
        $this->statusSlug = $statusSlug;
        $this->items = $items;
        $this->grossAmount = Decimal::money(Decimal::add(...array_map(
            fn (ImportedOrderItem $item): string => $item->grossAmount,
            $items,
        )));
        $this->fees = ImportedValue::money($fees, 'tarifas');
        $this->sellerShipping = ImportedValue::money($sellerShipping, 'frete do vendedor');
        $this->otherDiscounts = ImportedValue::money($otherDiscounts, 'outros descontos');
        $this->returnCost = ImportedValue::money($returnCost, 'custo de devolução');
        $this->expectedNetAmount = $expectedNetAmount === null || trim((string) $expectedNetAmount) === ''
            ? Decimal::money(Decimal::sub(
                $this->grossAmount,
                Decimal::add($this->fees, $this->sellerShipping, $this->otherDiscounts),
            ))
            : ImportedValue::money($expectedNetAmount, 'líquido previsto', allowNegative: true);
        $this->expectedPayoutDate = $expectedPayoutDate?->startOfDay();
        $this->receivedNetAmount = ImportedValue::optionalMoney($receivedNetAmount, 'líquido recebido');
        $this->payoutDate = $payoutDate?->startOfDay();
    }
}
