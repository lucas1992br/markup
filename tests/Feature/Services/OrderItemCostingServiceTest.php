<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Costs\ProductCostUpdater;
use App\Services\Profitability\OrderItemCostingService;
use Carbon\CarbonImmutable;

/**
 * Item of 1 unit sold on 15/03/2026 for 100,00 gross and 80,00 net.
 *
 * @param  array<string, mixed>  $attributes
 */
function itemSoldInMarch(?Product $product, array $attributes = [], ?Order $order = null): OrderItem
{
    $order ??= Order::factory()->create(['sold_at' => '2026-03-15']);

    $factory = OrderItem::factory()->for($order);
    $factory = $product === null ? $factory->unlinked() : $factory->forProduct($product);

    return $factory->create([
        'quantity' => 1,
        'unit_price' => '100.00',
        'gross_amount' => '100.00',
        'allocated_fees' => '15.00',
        'allocated_shipping' => '5.00',
        'allocated_discounts' => '0.00',
        'net_amount' => '80.00',
        ...$attributes,
    ]);
}

/**
 * Product costing 30,00 from 01/01/2026 and 40,00 from 01/04/2026, with packaging of 2,00.
 */
function productCostingThirtyInMarch(): Product
{
    $product = Product::factory()->create(['replacement_cost' => '40.00', 'packaging_cost' => '2.00']);

    ProductCost::factory()->for($product)->create(['cost' => '30.00', 'effective_from' => '2026-01-01']);
    ProductCost::factory()->for($product)->create(['cost' => '40.00', 'effective_from' => '2026-04-01']);

    return $product;
}

function marchParameters(string $taxRate = '0.0600'): PricingParameter
{
    return PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'tax_rate' => $taxRate]);
}

test('linked item receives the cost snapshot of the sale date and the margin', function () {
    marchParameters();
    $item = itemSoldInMarch(productCostingThirtyInMarch());

    app(OrderItemCostingService::class)->apply($item);

    expect($item->fresh())
        ->unit_cost->toBe('30.00')
        ->packaging_cost->toBe('2.00')
        ->tax_amount->toBe('6.00')
        ->contribution_margin->toBe('42.00');
});

test('changing the cost later and reapplying keeps the unit cost snapshot', function () {
    marchParameters();
    $product = productCostingThirtyInMarch();
    $item = itemSoldInMarch($product);
    $service = app(OrderItemCostingService::class);

    $service->apply($item);
    app(ProductCostUpdater::class)->update($product, '55.00', CarbonImmutable::parse('2026-03-01'));
    $product->update(['packaging_cost' => '9.00']);
    $service->apply($item->fresh());

    expect($item->fresh())
        ->unit_cost->toBe('30.00')
        ->packaging_cost->toBe('2.00')
        ->contribution_margin->toBe('42.00');
});

test('item recreated by an import receives a new snapshot', function () {
    marchParameters();
    $product = productCostingThirtyInMarch();
    $order = Order::factory()->create(['sold_at' => '2026-03-15']);
    $service = app(OrderItemCostingService::class);

    $service->apply(itemSoldInMarch($product, order: $order));
    app(ProductCostUpdater::class)->update($product, '35.00', CarbonImmutable::parse('2026-03-01'));
    $order->items()->delete();
    $recreated = $service->apply(itemSoldInMarch($product, order: $order));

    expect($recreated->fresh())
        ->unit_cost->toBe('35.00')
        ->contribution_margin->toBe('37.00');
});

test('unlinked item keeps snapshot, tax and margin null', function () {
    marchParameters();
    $item = itemSoldInMarch(null);

    app(OrderItemCostingService::class)->apply($item);

    expect($item->fresh())
        ->unit_cost->toBeNull()
        ->packaging_cost->toBeNull()
        ->tax_amount->toBeNull()
        ->contribution_margin->toBeNull();
});

test('without parameters for the competence tax and margin stay null', function () {
    PricingParameter::factory()->create(['competence_month' => '2026-02-01', 'tax_rate' => '0.0600']);
    $item = itemSoldInMarch(productCostingThirtyInMarch());

    app(OrderItemCostingService::class)->apply($item);

    expect($item->fresh())
        ->unit_cost->toBe('30.00')
        ->packaging_cost->toBe('2.00')
        ->tax_amount->toBeNull()
        ->contribution_margin->toBeNull();
});

test('canceled order item has no tax and margin equal to minus the return cost', function () {
    marchParameters();
    $order = Order::factory()->canceled()->create(['sold_at' => '2026-03-15']);
    $item = itemSoldInMarch(productCostingThirtyInMarch(), ['allocated_return_cost' => '15.00'], $order);

    app(OrderItemCostingService::class)->apply($item);

    expect($item->fresh())
        ->unit_cost->toBe('30.00')
        ->tax_amount->toBe('0.00')
        ->contribution_margin->toBe('-15.00');
});

test('recalculateTaxForCompetence updates tax and margin with the new tax rate', function () {
    $parameters = marchParameters('0.0600');
    $product = productCostingThirtyInMarch();
    $service = app(OrderItemCostingService::class);
    $marchItem = $service->apply(itemSoldInMarch($product));
    $aprilItem = $service->apply(itemSoldInMarch($product, order: Order::factory()->create(['sold_at' => '2026-04-10'])));
    $unlinkedItem = $service->apply(itemSoldInMarch(null));

    app(ProductCostUpdater::class)->update($product, '50.00', CarbonImmutable::parse('2026-03-01'));
    $parameters->update(['tax_rate' => '0.1000']);

    $recalculated = $service->recalculateTaxForCompetence(CarbonImmutable::parse('2026-03-20'));

    expect($recalculated)->toBe(1)
        ->and($marchItem->fresh())
        ->unit_cost->toBe('30.00')
        ->packaging_cost->toBe('2.00')
        ->tax_amount->toBe('10.00')
        ->contribution_margin->toBe('38.00')
        ->and($aprilItem->fresh())
        ->unit_cost->toBe('40.00')
        ->tax_amount->toBeNull()
        ->and($unlinkedItem->fresh())
        ->tax_amount->toBeNull()
        ->contribution_margin->toBeNull();
});

test('items waiting for parameters get their margin once the competence is recalculated', function () {
    $item = app(OrderItemCostingService::class)->apply(itemSoldInMarch(productCostingThirtyInMarch()));

    expect($item->fresh()->contribution_margin)->toBeNull();

    marchParameters('0.0600');
    app(OrderItemCostingService::class)->recalculateTaxForCompetence(CarbonImmutable::parse('2026-03-01'));

    expect($item->fresh())
        ->tax_amount->toBe('6.00')
        ->contribution_margin->toBe('42.00');
});

test('kit uses the cost of its components on the sale date', function () {
    marchParameters();
    $componentA = productCostingThirtyInMarch();
    $componentB = Product::factory()->create(['replacement_cost' => '5.00']);
    $kit = Product::factory()->create(['is_kit' => true, 'replacement_cost' => '999.00', 'packaging_cost' => '3.00']);
    $kit->components()->attach([$componentA->id => ['quantity' => 2], $componentB->id => ['quantity' => 1]]);
    $item = itemSoldInMarch($kit, [
        'unit_price' => '200.00',
        'gross_amount' => '200.00',
        'allocated_fees' => '0.00',
        'allocated_shipping' => '0.00',
        'net_amount' => '200.00',
    ]);

    app(OrderItemCostingService::class)->apply($item);

    expect($item->fresh())
        ->unit_cost->toBe('65.00')
        ->packaging_cost->toBe('3.00')
        ->tax_amount->toBe('12.00')
        ->contribution_margin->toBe('120.00');
});
