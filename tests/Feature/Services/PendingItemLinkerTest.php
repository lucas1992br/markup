<?php

use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Catalog\PendingItemLinker;

/**
 * Product costing 30,00 from 01/01/2026 and 40,00 from 01/04/2026, with packaging of 2,00.
 */
function linkerProduct(): Product
{
    $product = Product::factory()->create(['replacement_cost' => '40.00', 'packaging_cost' => '2.00']);

    ProductCost::factory()->for($product)->create(['cost' => '30.00', 'effective_from' => '2026-01-01']);
    ProductCost::factory()->for($product)->create(['cost' => '40.00', 'effective_from' => '2026-04-01']);

    return $product;
}

/**
 * Unlinked item of 1 unit sold for 100,00 gross and 80,00 net through the given listing code.
 *
 * @param  array<string, mixed>  $attributes
 */
function pendingItem(MarketplaceAccount $account, string $listingCode, string $soldAt = '2026-03-15', array $attributes = []): OrderItem
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => $soldAt]);

    return OrderItem::factory()->for($order)->unlinked()->create([
        'external_listing_code' => $listingCode,
        'external_variation' => '',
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

beforeEach(function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'tax_rate' => '0.0600']);
    PricingParameter::factory()->create(['competence_month' => '2026-05-01', 'tax_rate' => '0.0600']);
});

/**
 * Create the listing without firing the model events, so only the explicit linker call links.
 */
function quietListing(Product $product, MarketplaceAccount $account, string $code, string $variation = ''): Listing
{
    return Listing::withoutEvents(fn (): Listing => Listing::factory()->create([
        'product_id' => $product->id,
        'marketplace_account_id' => $account->id,
        'listing_code' => $code,
        'variation' => $variation,
    ]));
}

test('three pending items of the same listing are linked with their margin', function () {
    $account = MarketplaceAccount::factory()->create();
    $items = collect(range(1, 3))->map(fn (): OrderItem => pendingItem($account, 'MLB100'));
    $listing = quietListing(linkerProduct(), $account, 'MLB100');

    $linked = app(PendingItemLinker::class)->linkListing($listing);

    expect($linked)->toBe(3);

    foreach ($items as $item) {
        expect($item->fresh())
            ->product_id->toBe($listing->product_id)
            ->listing_id->toBe($listing->id)
            ->unit_cost->toBe('30.00')
            ->packaging_cost->toBe('2.00')
            ->tax_amount->toBe('6.00')
            ->contribution_margin->toBe('42.00');
    }
});

test('an item of another account with the same code stays pending', function () {
    $account = MarketplaceAccount::factory()->create();
    $otherAccountItem = pendingItem(MarketplaceAccount::factory()->create(), 'MLB100');
    pendingItem($account, 'MLB100');
    $listing = quietListing(linkerProduct(), $account, 'MLB100');

    expect(app(PendingItemLinker::class)->linkListing($listing))->toBe(1)
        ->and($otherAccountItem->fresh())
        ->product_id->toBeNull()
        ->listing_id->toBeNull()
        ->contribution_margin->toBeNull();
});

test('an item with a different variation is not linked', function () {
    $account = MarketplaceAccount::factory()->create();
    $blue = pendingItem($account, 'MLB100', attributes: ['external_variation' => 'Azul']);
    $red = pendingItem($account, 'MLB100', attributes: ['external_variation' => 'Vermelho']);
    $listing = quietListing(linkerProduct(), $account, 'MLB100', 'Azul');

    expect(app(PendingItemLinker::class)->linkListing($listing))->toBe(1)
        ->and($blue->fresh()->listing_id)->toBe($listing->id)
        ->and($red->fresh()->product_id)->toBeNull();
});

test('the snapshot uses the cost in force on each sale date', function () {
    $account = MarketplaceAccount::factory()->create();
    $march = pendingItem($account, 'MLB100', '2026-03-15');
    $may = pendingItem($account, 'MLB100', '2026-05-10');
    $listing = quietListing(linkerProduct(), $account, 'MLB100');

    app(PendingItemLinker::class)->linkListing($listing);

    expect($march->fresh())->unit_cost->toBe('30.00')->contribution_margin->toBe('42.00')
        ->and($may->fresh())->unit_cost->toBe('40.00')->contribution_margin->toBe('32.00');
});

test('running it again links nothing', function () {
    $account = MarketplaceAccount::factory()->create();
    pendingItem($account, 'MLB100');
    $listing = quietListing(linkerProduct(), $account, 'MLB100');
    $linker = app(PendingItemLinker::class);

    expect($linker->linkListing($listing))->toBe(1)
        ->and($linker->linkListing($listing))->toBe(0)
        ->and(OrderItem::query()->unlinked()->count())->toBe(0);
});
