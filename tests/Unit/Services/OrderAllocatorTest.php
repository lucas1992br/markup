<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Profitability\OrderAllocator;
use App\Support\Decimal;

/**
 * Unsaved order items with the given gross amounts.
 *
 * @param  list<string>  $grossAmounts
 * @return list<OrderItem>
 */
function itemsWithGross(array $grossAmounts): array
{
    return array_map(fn (string $gross): OrderItem => new OrderItem(['quantity' => 1, 'gross_amount' => $gross]), $grossAmounts);
}

test('a single item receives 100% of the order amounts', function () {
    $order = new Order(['fees' => '12.34', 'seller_shipping' => '5.00', 'other_discounts' => '1.50', 'return_cost' => '7.00']);

    [$item] = app(OrderAllocator::class)->allocate($order, itemsWithGross(['100.00']))->all();

    expect($item->allocated_fees)->toBe('12.34')
        ->and($item->allocated_shipping)->toBe('5.00')
        ->and($item->allocated_discounts)->toBe('1.50')
        ->and($item->allocated_return_cost)->toBe('7.00');
});

test('allocations of 33,33/33,33/33,34 with fees of 10,00 add up to exactly 10,00', function () {
    $order = new Order(['fees' => '10.00', 'seller_shipping' => '0.01', 'other_discounts' => '0.00', 'return_cost' => '0.00']);

    $items = app(OrderAllocator::class)->allocate($order, itemsWithGross(['33.33', '33.33', '33.34']));

    expect($items->pluck('allocated_fees')->all())->toBe(['3.33', '3.33', '3.34'])
        ->and(Decimal::money(Decimal::add(...$items->pluck('allocated_fees')->all())))->toBe('10.00')
        ->and(Decimal::money(Decimal::add(...$items->pluck('allocated_shipping')->all())))->toBe('0.01');
});

test('allocations add up to the order amount for any number of items', function (int $itemCount) {
    $order = new Order(['fees' => '99.97', 'seller_shipping' => '13.13', 'other_discounts' => '0.07', 'return_cost' => '21.11']);
    $grossAmounts = array_map(fn (int $index): string => Decimal::money(Decimal::add('17.29', (string) ($index * 3))), range(1, $itemCount));

    $items = app(OrderAllocator::class)->allocate($order, itemsWithGross($grossAmounts));

    expect(Decimal::money(Decimal::add(...$items->pluck('allocated_fees')->all())))->toBe('99.97')
        ->and(Decimal::money(Decimal::add(...$items->pluck('allocated_shipping')->all())))->toBe('13.13')
        ->and(Decimal::money(Decimal::add(...$items->pluck('allocated_discounts')->all())))->toBe('0.07')
        ->and(Decimal::money(Decimal::add(...$items->pluck('allocated_return_cost')->all())))->toBe('21.11');
})->with([1, 2, 3, 7, 13]);

test('an order whose items gross is zero splits the amounts evenly without errors', function () {
    $order = new Order(['fees' => '10.00', 'seller_shipping' => '0.00', 'other_discounts' => '0.00', 'return_cost' => '0.00']);

    $items = app(OrderAllocator::class)->allocate($order, itemsWithGross(['0.00', '0.00', '0.00']));

    expect($items->pluck('allocated_fees')->all())->toBe(['3.33', '3.33', '3.34'])
        ->and($items->pluck('net_amount')->all())->toBe(['-3.33', '-3.33', '-3.34']);
});

test('net amount is gross minus allocated fees, shipping and discounts', function () {
    $order = new Order(['fees' => '20.00', 'seller_shipping' => '10.00', 'other_discounts' => '4.00', 'return_cost' => '50.00']);

    $items = app(OrderAllocator::class)->allocate($order, itemsWithGross(['150.00', '50.00']));

    expect($items->pluck('allocated_fees')->all())->toBe(['15.00', '5.00'])
        ->and($items->pluck('allocated_shipping')->all())->toBe(['7.50', '2.50'])
        ->and($items->pluck('allocated_discounts')->all())->toBe(['3.00', '1.00'])
        ->and($items->pluck('net_amount')->all())->toBe(['124.50', '41.50']);
});

test('uses the persisted order items when no items are given', function () {
    $order = Order::factory()->create(['fees' => '9.00', 'seller_shipping' => '0.00', 'other_discounts' => '0.00']);
    OrderItem::factory()->for($order)->count(3)->create(['quantity' => 1, 'unit_price' => '10.00', 'gross_amount' => '10.00']);

    $items = app(OrderAllocator::class)->allocate($order->load('items'));

    expect($items)->toHaveCount(3)
        ->and($items->pluck('allocated_fees')->all())->toBe(['3.00', '3.00', '3.00']);
});
