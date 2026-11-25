<?php

namespace App\Services\Profitability;

use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Decimal;
use BcMath\Number;
use Illuminate\Support\Collection;

/**
 * Distributes the order-level amounts (fees, seller shipping, other discounts and return cost)
 * among its items proportionally to each item `gross_amount`.
 *
 * `allocated_item = order_amount × (item_gross ÷ Σ items_gross)`, rounded half-up to the cent;
 * the last item absorbs the rounding difference so the allocations always add up to the order
 * amount. When the items gross adds up to zero the amounts are split evenly.
 *
 * The item `net_amount` becomes `gross − allocated_fees − allocated_shipping − allocated_discounts`
 * (the return cost is only used by the margin of orders without revenue). Marketplace fees
 * registered in the system are never used here. Items are changed in memory, not persisted.
 */
class OrderAllocator
{
    /**
     * Order columns allocated to the item columns.
     *
     * @var array<string, string>
     */
    private const array ALLOCATIONS = [
        'fees' => 'allocated_fees',
        'seller_shipping' => 'allocated_shipping',
        'other_discounts' => 'allocated_discounts',
        'return_cost' => 'allocated_return_cost',
    ];

    /**
     * Allocate the order amounts among the given items (the order items when omitted).
     *
     * @param  iterable<int, OrderItem>|null  $items
     * @return Collection<int, OrderItem>
     */
    public function allocate(Order $order, ?iterable $items = null): Collection
    {
        /** @var Collection<int, OrderItem> $items */
        $items = collect($items ?? $order->items)->values();

        if ($items->isEmpty()) {
            return $items;
        }

        $shares = $this->shares($items);

        foreach (self::ALLOCATIONS as $orderColumn => $itemColumn) {
            $this->distribute(Decimal::money($order->{$orderColumn} ?? '0'), $items, $shares, $itemColumn);
        }

        foreach ($items as $item) {
            $item->net_amount = Decimal::money(Decimal::sub(
                $item->gross_amount,
                Decimal::add($item->allocated_fees, $item->allocated_shipping, $item->allocated_discounts),
            ));
        }

        return $items;
    }

    /**
     * Fraction of the order owned by each item: its gross over the items gross, or an even split
     * when the items gross is zero.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, Number>
     */
    private function shares(Collection $items): array
    {
        $totalGross = Decimal::add(...$items->map(fn (OrderItem $item): string => Decimal::money($item->gross_amount ?? '0'))->all());

        if (Decimal::isZero($totalGross)) {
            $evenShare = Decimal::div(1, $items->count());

            return array_fill(0, $items->count(), $evenShare);
        }

        return $items
            ->map(fn (OrderItem $item): Number => Decimal::div(Decimal::money($item->gross_amount ?? '0'), $totalGross))
            ->all();
    }

    /**
     * Split the amount among the items using the shares; the last item takes the remainder.
     *
     * @param  Collection<int, OrderItem>  $items
     * @param  array<int, Number>  $shares
     */
    private function distribute(string $amount, Collection $items, array $shares, string $itemColumn): void
    {
        $allocated = new Number('0');
        $lastIndex = $items->count() - 1;

        foreach ($items as $index => $item) {
            $portion = $index === $lastIndex
                ? Decimal::money(Decimal::sub($amount, $allocated))
                : Decimal::money(Decimal::mul($amount, $shares[$index]));

            $item->{$itemColumn} = $portion;
            $allocated = $allocated->add(Decimal::of($portion));
        }
    }
}
