<?php

namespace App\Services\Profitability;

use App\Support\Decimal;
use BcMath\Number;

/**
 * Contribution margin (MC) of an order item.
 *
 * - Order generating revenue: `tax = gross × tax_rate` and
 *   `MC = net − (unit_cost + packaging_cost) × quantity − tax`.
 * - Order without revenue (canceled/returned): `tax = 0` and `MC = −allocated_return_cost`.
 * - `MC% = MC ÷ gross` (`null` when gross is zero).
 *
 * Fixed expenses and the marketplace fees registered in the system never take part in it.
 */
class ContributionMarginCalculator
{
    /**
     * Compute the tax, margin and margin rate of an item.
     */
    public function forItem(
        Number|string $grossAmount,
        Number|string $netAmount,
        int $quantity,
        Number|string $unitCost,
        Number|string $packagingCost,
        Number|string $taxRate,
        bool $generatesRevenue = true,
        Number|string $allocatedReturnCost = '0',
    ): ContributionMargin {
        if (! $generatesRevenue) {
            $taxAmount = Decimal::money('0');
            $contributionMargin = Decimal::money(Decimal::sub('0', Decimal::money($allocatedReturnCost)));
        } else {
            $taxAmount = Decimal::money(Decimal::mul($grossAmount, $taxRate));
            $productCost = Decimal::mul(Decimal::add($unitCost, $packagingCost), $quantity);
            $contributionMargin = Decimal::money(Decimal::sub(Decimal::sub($netAmount, $productCost), $taxAmount));
        }

        return new ContributionMargin(
            taxAmount: $taxAmount,
            contributionMargin: $contributionMargin,
            marginRate: $this->marginRate($contributionMargin, $grossAmount),
        );
    }

    /**
     * Margin rate (MC%) as a 4-decimal fraction: MC ÷ gross, or `null` when gross is zero.
     */
    public function marginRate(Number|string $contributionMargin, Number|string $grossAmount): ?string
    {
        if (Decimal::isZero($grossAmount)) {
            return null;
        }

        return Decimal::percent(Decimal::div($contributionMargin, $grossAmount));
    }
}
