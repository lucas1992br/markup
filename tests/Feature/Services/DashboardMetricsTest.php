<?php

use App\Models\Listing;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Profitability\DashboardMetrics;
use App\Services\Profitability\MarketplaceProfitability;
use Carbon\CarbonImmutable;

/**
 * Twelve SKUs sold in March/2026: SKU-i has MC = 10·i over a gross of 1000 − 50·i (MC % grows
 * with i). Odd SKUs sell on Mercado Livre, even ones on Shopee.
 */
function seedDashboardMonth(): void
{
    $mercadoLivre = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();
    $shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();

    foreach (range(1, 12) as $index) {
        $gross = number_format(1000 - 50 * $index, 2, '.', '');
        $order = Order::factory()->forAccount($index % 2 === 1 ? $mercadoLivre : $shopee)->create([
            'sold_at' => '2026-03-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            'gross_amount' => $gross,
            'fees' => '0.00',
            'seller_shipping' => '0.00',
            'expected_net_amount' => $gross,
        ]);

        OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => sprintf('SKU-%02d', $index)]))->create([
            'quantity' => 1,
            'unit_price' => $gross,
            'gross_amount' => $gross,
            'net_amount' => $gross,
            'contribution_margin' => number_format(10 * $index, 2, '.', ''),
        ]);
    }
}

/**
 * Listings of a product costing 40,00 at the given prices; with the March parameters and a 16%
 * commission, prices below ~86 are under the 15% target margin.
 */
function productListedAt(MarketplaceAccount $account, string ...$prices): Product
{
    $product = Product::factory()->create(['replacement_cost' => '38.00', 'packaging_cost' => '2.00']);

    foreach ($prices as $price) {
        Listing::factory()->for($account)->create(['product_id' => $product->id, 'current_price' => $price]);
    }

    return $product;
}

test('returns the totals and the MC % by marketplace of the month', function () {
    seedDashboardMonth();
    Order::factory()->create(['sold_at' => '2026-04-01', 'gross_amount' => '999.00']);

    $summary = app(DashboardMetrics::class)->forMonth(CarbonImmutable::parse('2026-03-17'));

    expect($summary)
        ->grossAmount->toBe('8100.00')
        ->netAmount->toBe('8100.00')
        ->contributionMarginTotal->toBe('780.00')
        ->marginRate->toBe('0.0963');

    expect($summary->marginRateByMarketplace->map(fn (MarketplaceProfitability $line): array => [$line->marketplaceName, $line->marginRate])->all())
        ->toBe([['Mercado Livre', '0.0857'], ['Shopee', '0.1077']]);
});

test('top 10 is ordered by MC total and the worst 10 by MC %', function () {
    seedDashboardMonth();

    $summary = app(DashboardMetrics::class)->forMonth(CarbonImmutable::parse('2026-03-01'));

    expect($summary->topSkus->pluck('sku')->all())
        ->toBe(['SKU-12', 'SKU-11', 'SKU-10', 'SKU-09', 'SKU-08', 'SKU-07', 'SKU-06', 'SKU-05', 'SKU-04', 'SKU-03'])
        ->and($summary->worstSkus->pluck('sku')->all())
        ->toBe(['SKU-01', 'SKU-02', 'SKU-03', 'SKU-04', 'SKU-05', 'SKU-06', 'SKU-07', 'SKU-08', 'SKU-09', 'SKU-10'])
        ->and($summary->worstSkus->first()->marginRate)->toBe('0.0105');
});

test('counts the products with some listing below the target margin and the unlinked SKU groups', function () {
    PricingParameter::factory()->create([
        'competence_month' => '2026-03-01',
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);
    $account = MarketplaceAccount::factory()->create();
    MarketplaceFee::factory()->for($account)->create(['commission_rate' => '0.1600', 'effective_from' => '2026-01-01']);

    productListedAt($account, '100.00');
    productListedAt($account, '80.00', '60.00');
    productListedAt($account, '100.00', '70.00');

    $order = Order::factory()->create(['sold_at' => '2026-02-10']);
    OrderItem::factory()->for($order)->unlinked()->count(2)->sequence(['external_listing_code' => 'MLB-1'], ['external_listing_code' => 'MLB-2'])->create();

    $summary = app(DashboardMetrics::class)->forMonth(CarbonImmutable::parse('2026-03-01'));

    expect($summary->productsBelowTargetCount)->toBe(2)
        ->and($summary->unlinkedGroupsCount)->toBe(2);
});

test('a month without orders returns zeros and empty lists', function () {
    $summary = app(DashboardMetrics::class)->forMonth(CarbonImmutable::parse('2026-05-01'));

    expect($summary)
        ->grossAmount->toBe('0.00')
        ->netAmount->toBe('0.00')
        ->contributionMarginTotal->toBe('0.00')
        ->marginRate->toBeNull()
        ->productsBelowTargetCount->toBe(0)
        ->unlinkedGroupsCount->toBe(0)
        ->and($summary->marginRateByMarketplace)->toBeEmpty()
        ->and($summary->topSkus)->toBeEmpty()
        ->and($summary->worstSkus)->toBeEmpty();
});
