<?php

namespace App\Imports\Data;

use App\Imports\Exceptions\InvalidImportedDataException;
use App\Support\Decimal;

/**
 * One item of an imported order, in the internal format shared by every marketplace importer:
 * the external identifiers of the listing (used to find the internal product) and the sale amounts
 * as 2-place decimal strings.
 */
final readonly class ImportedOrderItem
{
    /**
     * Listing code on the marketplace (`order_items.external_listing_code`).
     */
    public string $listingCode;

    /**
     * Seller SKU informed by the marketplace, when any (`order_items.external_sku`).
     */
    public ?string $sku;

    /**
     * Listing variation; empty when the listing has no variation (`order_items.external_variation`).
     */
    public string $variation;

    public int $quantity;

    public string $unitPrice;

    /**
     * Item gross amount; `unit_price × quantity` when the marketplace does not inform it.
     */
    public string $grossAmount;

    /**
     * @throws InvalidImportedDataException when a field cannot be imported.
     */
    public function __construct(
        string $listingCode,
        int $quantity,
        string|int $unitPrice,
        ?string $sku = null,
        ?string $variation = '',
        string|int|null $grossAmount = null,
    ) {
        if ($quantity <= 0) {
            throw new InvalidImportedDataException("Quantidade inválida: {$quantity}.");
        }

        $this->listingCode = ImportedValue::requiredText($listingCode, 'código do anúncio');
        $this->sku = $sku === null || trim($sku) === '' ? null : trim($sku);
        $this->variation = trim($variation ?? '');
        $this->quantity = $quantity;
        $this->unitPrice = ImportedValue::money($unitPrice, 'preço unitário');
        $this->grossAmount = $grossAmount === null || trim((string) $grossAmount) === ''
            ? Decimal::money(Decimal::mul($this->unitPrice, $quantity))
            : ImportedValue::money($grossAmount, 'valor bruto do item');
    }
}
