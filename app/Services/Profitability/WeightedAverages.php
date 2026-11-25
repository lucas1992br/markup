<?php

namespace App\Services\Profitability;

use App\Models\OrderItem;
use App\Support\Decimal;
use BcMath\Number;

/**
 * Weighted aggregate metrics of a set of order items — never the simple average of percentages.
 *
 * - `marginPerUnit = Σ MC ÷ Σ quantity` (money, 2 decimal places);
 * - `marginRate = Σ MC ÷ Σ gross` (fraction, 4 decimal places), where the gross of items of
 *   orders without revenue (canceled/returned) counts as 0.
 *
 * Items without a contribution margin (unlinked or waiting for parameters) are ignored. Each item
 * may be an {@see OrderItem} or an array/object with `contribution_margin`, `quantity`,
 * `gross_amount` and optionally `generates_revenue` (defaults to the item order status, or true).
 * A zero denominator returns `null`.
 */
class WeightedAverages
{
    /**
     * Weighted margin per unit: Σ MC ÷ Σ quantity.
     *
     * @param  iterable<int, mixed>  $items
     */
    public function marginPerUnit(iterable $items): ?string
    {
        [$totalMargin, $totalQuantity] = $this->totals($items, fn (mixed $item): string => (string) (int) data_get($item, 'quantity', 0));

        return $this->marginPerUnitFromTotals($totalMargin, $totalQuantity);
    }

    /**
     * Weighted margin rate: Σ MC ÷ Σ gross (gross of orders without revenue counts 0).
     *
     * @param  iterable<int, mixed>  $items
     */
    public function marginRate(iterable $items): ?string
    {
        [$totalMargin, $totalGross] = $this->totals(
            $items,
            fn (mixed $item): string => $this->generatesRevenue($item) ? (string) data_get($item, 'gross_amount', '0') : '0',
        );

        return $this->marginRateFromTotals($totalMargin, $totalGross);
    }

    /**
     * Margin per unit from already aggregated totals (e.g. SQL sums).
     */
    public function marginPerUnitFromTotals(Number|string|int $totalMargin, Number|string|int $totalQuantity): ?string
    {
        if (Decimal::isZero($totalQuantity)) {
            return null;
        }

        return Decimal::money(Decimal::div($totalMargin, $totalQuantity));
    }

    /**
     * Margin rate from already aggregated totals (e.g. SQL sums).
     */
    public function marginRateFromTotals(Number|string|int $totalMargin, Number|string|int $totalGross): ?string
    {
        if (Decimal::isZero($totalGross)) {
            return null;
        }

        return Decimal::percent(Decimal::div($totalMargin, $totalGross));
    }

    /**
     * Σ MC and Σ weight of the items that have a contribution margin.
     *
     * @param  iterable<int, mixed>  $items
     * @param  callable(mixed): string  $weight
     * @return array{0: Number, 1: Number}
     */
    private function totals(iterable $items, callable $weight): array
    {
        $totalMargin = new Number('0');
        $totalWeight = new Number('0');

        foreach ($items as $item) {
            $margin = data_get($item, 'contribution_margin');

            if ($margin === null) {
                continue;
            }

            $totalMargin = $totalMargin->add(Decimal::of((string) $margin));
            $totalWeight = $totalWeight->add(Decimal::of($weight($item)));
        }

        return [$totalMargin, $totalWeight];
    }

    /**
     * Whether the item order generates revenue: an explicit `generates_revenue` value wins,
     * then the item order status; defaults to true.
     */
    private function generatesRevenue(mixed $item): bool
    {
        $generatesRevenue = data_get($item, 'generates_revenue');

        if ($generatesRevenue === null && $item instanceof OrderItem) {
            $generatesRevenue = $item->order->orderStatus->generates_revenue;
        }

        return $generatesRevenue === null ? true : (bool) $generatesRevenue;
    }
}
