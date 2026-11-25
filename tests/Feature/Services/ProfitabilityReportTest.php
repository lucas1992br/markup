<?php

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Profitability\AccountProfitability;
use App\Services\Profitability\ProfitabilityReport;
use App\Services\Profitability\SkuProfitability;
use Carbon\CarbonImmutable;

function reportOrder(MarketplaceAccount $account, string $soldAt, string $gross, string $net, bool $canceled = false): Order
{
    $factory = Order::factory()->forAccount($account);

    return ($canceled ? $factory->canceled() : $factory)->create([
        'sold_at' => $soldAt,
        'gross_amount' => $gross,
        'fees' => '0.00',
        'seller_shipping' => '0.00',
        'expected_net_amount' => $net,
    ]);
}

function reportItem(Order $order, ?Product $product, int $quantity, string $gross, string $net, ?string $margin, string $returnCost = '0.00'): OrderItem
{
    $factory = OrderItem::factory()->for($order);
    $factory = $product === null ? $factory->unlinked() : $factory->forProduct($product);

    return $factory->create([
        'quantity' => $quantity,
        'unit_price' => $gross,
        'gross_amount' => $gross,
        'allocated_fees' => '0.00',
        'net_amount' => $net,
        'allocated_return_cost' => $returnCost,
        'contribution_margin' => $margin,
    ]);
}

/**
 * @return array{0: CarbonImmutable, 1: CarbonImmutable}
 */
function march2026(): array
{
    return [CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')];
}

/**
 * @param  iterable<SkuProfitability>  $lines
 * @return list<array<string, mixed>>
 */
function skuLinesOf(iterable $lines): array
{
    return collect($lines)->map(fn (SkuProfitability $line): array => [
        'sku' => $line->sku,
        'marketplace' => $line->marketplaceName,
        'units' => $line->units,
        'gross' => $line->grossAmount,
        'net' => $line->netAmount,
        'margin' => $line->contributionMarginTotal,
        'per_unit' => $line->marginPerUnit,
        'rate' => $line->marginRate,
    ])->all();
}

beforeEach(function () {
    $this->report = app(ProfitabilityReport::class);

    $this->mercadoLivre = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create(['store_name' => 'Loja ML']);
    $this->shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Shopee']);

    $this->skuA = Product::factory()->create(['sku' => 'SKU-A', 'name' => 'Produto A']);
    $this->skuB = Product::factory()->create(['sku' => 'SKU-B', 'name' => 'Produto B']);

    $mlOrder = reportOrder($this->mercadoLivre, '2026-03-05', '300.00', '260.00');
    reportItem($mlOrder, $this->skuA, 2, '200.00', '170.00', '50.00');
    reportItem($mlOrder, $this->skuB, 1, '100.00', '90.00', '10.00');

    reportItem(reportOrder($this->shopee, '2026-03-10', '150.00', '120.00'), $this->skuA, 1, '150.00', '120.00', '45.00');

    $canceled = reportOrder($this->shopee, '2026-03-12', '80.00', '60.00', canceled: true);
    reportItem($canceled, $this->skuB, 1, '80.00', '60.00', '-12.00', returnCost: '12.00');

    reportItem(reportOrder($this->mercadoLivre, '2026-03-20', '50.00', '40.00'), null, 1, '50.00', '40.00', null);
    reportItem(reportOrder($this->shopee, '2026-03-25', '70.00', '60.00'), $this->skuB, 1, '70.00', '60.00', null);

    reportItem(reportOrder($this->mercadoLivre, '2026-04-02', '500.00', '450.00'), $this->skuA, 5, '500.00', '450.00', '999.00');
});

test('2 SKUs in 2 marketplaces aggregate correctly by SKU and by SKU × marketplace', function () {
    expect(skuLinesOf($this->report->bySku(...march2026())))->toBe([
        ['sku' => 'SKU-A', 'marketplace' => null, 'units' => 3, 'gross' => '350.00', 'net' => '290.00', 'margin' => '95.00', 'per_unit' => '31.67', 'rate' => '0.2714'],
        ['sku' => 'SKU-B', 'marketplace' => null, 'units' => 2, 'gross' => '100.00', 'net' => '90.00', 'margin' => '-2.00', 'per_unit' => '-1.00', 'rate' => '-0.0200'],
    ]);

    expect(skuLinesOf($this->report->bySkuAndMarketplace(...march2026())))->toBe([
        ['sku' => 'SKU-A', 'marketplace' => 'Mercado Livre', 'units' => 2, 'gross' => '200.00', 'net' => '170.00', 'margin' => '50.00', 'per_unit' => '25.00', 'rate' => '0.2500'],
        ['sku' => 'SKU-A', 'marketplace' => 'Shopee', 'units' => 1, 'gross' => '150.00', 'net' => '120.00', 'margin' => '45.00', 'per_unit' => '45.00', 'rate' => '0.3000'],
        ['sku' => 'SKU-B', 'marketplace' => 'Mercado Livre', 'units' => 1, 'gross' => '100.00', 'net' => '90.00', 'margin' => '10.00', 'per_unit' => '10.00', 'rate' => '0.1000'],
        ['sku' => 'SKU-B', 'marketplace' => 'Shopee', 'units' => 1, 'gross' => '0.00', 'net' => '0.00', 'margin' => '-12.00', 'per_unit' => '-12.00', 'rate' => null],
    ]);
});

test('MC% is weighted by gross, not the average of the item rates', function () {
    $lineA = $this->report->bySku(...march2026())->firstWhere('sku', 'SKU-A');

    // Items at 25% (gross 200) and 30% (gross 150): simple average 27,50%, weighted 95 ÷ 350.
    expect($lineA->marginRate)->toBe('0.2714')
        ->and($lineA->marginPerUnit)->toBe('31.67');

    $marketplaces = $this->report->byMarketplace(...march2026());

    expect($marketplaces->pluck('marginRate', 'marketplaceName')->all())->toBe([
        'Mercado Livre' => '0.2000',
        'Shopee' => '0.2200',
    ]);
});

test('a canceled order contributes −return_cost to the MC and 0 to the gross amount', function () {
    $canceledOnly = $this->report->bySku(...march2026(), accountIds: [$this->shopee->id])->firstWhere('sku', 'SKU-B');

    expect($canceledOnly)
        ->units->toBe(1)
        ->grossAmount->toBe('0.00')
        ->netAmount->toBe('0.00')
        ->contributionMarginTotal->toBe('-12.00')
        ->marginRate->toBeNull();
});

test('unlinked items stay out of the SKU lines and are counted apart with items awaiting parameters', function () {
    $lines = $this->report->bySku(...march2026());

    expect($lines)->toHaveCount(2)
        ->and($lines->sum('units'))->toBe(5);

    expect($this->report->pending(...march2026()))
        ->unlinkedItemsCount->toBe(1)
        ->unlinkedGrossAmount->toBe('50.00')
        ->awaitingParametersItemsCount->toBe(1)
        ->awaitingParametersGrossAmount->toBe('70.00')
        ->hasPending()->toBeTrue();
});

test('account totals of gross and net amounts match the sum of the imported orders of the period', function () {
    $totals = $this->report->accountTotals(...march2026())
        ->map(fn (AccountProfitability $account): array => [
            $account->storeName,
            $account->ordersCount,
            $account->grossAmount,
            $account->netAmount,
            $account->contributionMarginTotal,
        ])->all();

    expect($totals)->toBe([
        ['Loja ML', 2, '350.00', '300.00', '60.00'],
        ['Loja Shopee', 3, '220.00', '180.00', '33.00'],
    ]);

    $paidOrders = Order::query()->soldBetween(...march2026())->generatingRevenue();

    expect($this->report->totals(...march2026()))
        ->grossAmount->toBe(number_format((float) $paidOrders->sum('gross_amount'), 2, '.', ''))
        ->netAmount->toBe(number_format((float) $paidOrders->sum('expected_net_amount'), 2, '.', ''))
        ->contributionMarginTotal->toBe('93.00');
});

test('respects the period and the account filter', function () {
    $april = $this->report->bySku(CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-04-30'));

    expect(skuLinesOf($april))->toBe([
        ['sku' => 'SKU-A', 'marketplace' => null, 'units' => 5, 'gross' => '500.00', 'net' => '450.00', 'margin' => '999.00', 'per_unit' => '199.80', 'rate' => '1.9980'],
    ]);

    $mercadoLivreOnly = $this->report->bySku(...march2026(), accountIds: [$this->mercadoLivre->id]);

    expect($mercadoLivreOnly->pluck('contributionMarginTotal', 'sku')->all())->toBe(['SKU-A' => '50.00', 'SKU-B' => '10.00'])
        ->and($this->report->pending(...march2026(), accountIds: [$this->mercadoLivre->id])->awaitingParametersItemsCount)->toBe(0)
        ->and($this->report->bySku(CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31')))->toBeEmpty();
});

test('sorts SKU lines by any column, rows without the value last', function () {
    expect($this->report->bySku(...march2026(), sortColumn: 'contribution_margin_total', direction: 'asc')->pluck('sku')->all())
        ->toBe(['SKU-B', 'SKU-A'])
        ->and($this->report->bySku(...march2026(), sortColumn: 'units', direction: 'desc')->pluck('sku')->all())
        ->toBe(['SKU-A', 'SKU-B'])
        ->and($this->report->bySku(...march2026(), sortColumn: 'margin_rate', direction: 'asc', limit: 1)->pluck('sku')->all())
        ->toBe(['SKU-B']);
});
