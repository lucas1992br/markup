<?php

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ImportedOrderItem;
use App\Models\Import;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Imports\OrderUpsertService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->account = MarketplaceAccount::factory()->create();

    $product = Product::factory()->create(['packaging_cost' => '2.00', 'is_kit' => false]);
    ProductCost::factory()->for($product)->create(['cost' => '30.00', 'effective_from' => '2026-01-01']);
    $this->listing = Listing::factory()->for($product)->for($this->account)->create(['listing_code' => 'LST-A', 'variation' => '']);

    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'tax_rate' => '0.0600']);
});

/**
 * Order PED-1 sold on 15/03/2026: LST-A (linked) for 100,00, plus the given items; fees 10,00 and shipping 5,00.
 *
 * @param  list<ImportedOrderItem>  $extraItems
 */
function importedOrderPed1(string $status = 'entregue', string $returnCost = '0', array $extraItems = []): ImportedOrder
{
    return new ImportedOrder(
        orderCode: 'PED-1',
        soldAt: CarbonImmutable::parse('2026-03-15'),
        statusSlug: $status,
        items: [new ImportedOrderItem('LST-A', 1, '100.00', sku: 'SKU-A'), ...$extraItems],
        fees: '10.00',
        sellerShipping: '5.00',
        returnCost: $returnCost,
    );
}

function upsertOrder(MarketplaceAccount $account, ImportedOrder $order, ?Import $import = null): Order
{
    $import ??= Import::factory()->create(['marketplace_account_id' => $account->id]);

    return app(OrderUpsertService::class)->upsert($account, $order, $import);
}

test('first import creates the order and its items with the contribution margin', function () {
    $order = upsertOrder($this->account, importedOrderPed1());

    expect($order->fresh())
        ->marketplace_account_id->toBe($this->account->id)
        ->gross_amount->toBe('100.00')
        ->fees->toBe('10.00')
        ->expected_net_amount->toBe('85.00')
        ->and($order->items()->sole())
        ->product_id->toBe($this->listing->product_id)
        ->listing_id->toBe($this->listing->id)
        ->allocated_fees->toBe('10.00')
        ->allocated_shipping->toBe('5.00')
        ->net_amount->toBe('85.00')
        ->unit_cost->toBe('30.00')
        ->packaging_cost->toBe('2.00')
        ->tax_amount->toBe('6.00')
        ->contribution_margin->toBe('47.00');
});

test('importing the same order twice does not duplicate orders nor items and keeps the totals', function () {
    $twoItems = fn (): ImportedOrder => importedOrderPed1(extraItems: [new ImportedOrderItem('LST-X', 2, '25.00')]);

    upsertOrder($this->account, $twoItems());
    $order = upsertOrder($this->account, $twoItems());

    expect(Order::count())->toBe(1)
        ->and(OrderItem::count())->toBe(2)
        ->and($order->fresh()->gross_amount)->toBe('150.00')
        ->and(OrderItem::sum('allocated_fees'))->toEqual('10.00')
        ->and(OrderItem::where('external_listing_code', 'LST-A')->value('contribution_margin'))->toBe('52.00');
});

test('changing the status to returned removes the revenue and the margin becomes minus the return cost', function () {
    upsertOrder($this->account, importedOrderPed1('entregue'));

    $order = upsertOrder($this->account, importedOrderPed1('devolvido', returnCost: '15.00'));

    expect($order->fresh()->orderStatus->slug)->toBe(OrderStatus::RETURNED)
        ->and(Order::generatingRevenue()->count())->toBe(0)
        ->and(Order::count())->toBe(1)
        ->and($order->items()->sole())
        ->allocated_return_cost->toBe('15.00')
        ->tax_amount->toBe('0.00')
        ->contribution_margin->toBe('-15.00');
});

test('item without listing stays unlinked keeping the external identifiers', function () {
    $order = upsertOrder($this->account, importedOrderPed1(extraItems: [
        new ImportedOrderItem('LST-A', 1, '50.00', sku: 'SKU-A-AZUL', variation: 'Azul'),
    ]));

    expect($order->items()->unlinked()->sole())
        ->product_id->toBeNull()
        ->listing_id->toBeNull()
        ->external_listing_code->toBe('LST-A')
        ->external_sku->toBe('SKU-A-AZUL')
        ->external_variation->toBe('Azul')
        ->unit_cost->toBeNull()
        ->contribution_margin->toBeNull()
        ->and($order->items()->linked()->count())->toBe(1);
});

test('same order code in another account creates a separate order', function () {
    $otherAccount = MarketplaceAccount::factory()->create();

    upsertOrder($this->account, importedOrderPed1());
    upsertOrder($otherAccount, importedOrderPed1());

    expect(Order::where('order_code', 'PED-1')->pluck('marketplace_account_id')->sort()->values()->all())
        ->toBe(collect([$this->account->id, $otherAccount->id])->sort()->values()->all())
        ->and(OrderItem::count())->toBe(2)
        ->and(Order::where('marketplace_account_id', $otherAccount->id)->sole()->items()->sole()->product_id)->toBeNull();
});

test('order import id points to the last import that wrote it', function () {
    $first = Import::factory()->create(['marketplace_account_id' => $this->account->id]);
    $second = Import::factory()->create(['marketplace_account_id' => $this->account->id]);

    upsertOrder($this->account, importedOrderPed1(), $first);
    $order = upsertOrder($this->account, importedOrderPed1(), $second);

    expect($order->fresh()->import_id)->toBe($second->id)
        ->and($second->orders()->count())->toBe(1)
        ->and($first->orders()->count())->toBe(0);
});
