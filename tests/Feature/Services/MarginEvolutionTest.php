<?php

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Profitability\MarginEvolution;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
});

/**
 * Sell the product on the account on the given date.
 */
function sellForEvolution(MarketplaceAccount $account, Product $product, string $soldAt, string $gross, string $margin): void
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => $soldAt, 'gross_amount' => $gross]);

    OrderItem::factory()->for($order)->forProduct($product)->create([
        'quantity' => 1,
        'unit_price' => $gross,
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => $margin,
    ]);
}

test('returns 12 monthly points ending in the current month', function () {
    $evolution = app(MarginEvolution::class)->forProduct(Product::factory()->create());

    expect($evolution->months)->toHaveCount(12)
        ->and($evolution->months[0]->format('Y-m'))->toBe('2025-07')
        ->and($evolution->months[11]->format('Y-m'))->toBe('2026-06')
        ->and($evolution->consolidated)->toBe(array_fill(0, 12, null))
        ->and($evolution->hasSales())->toBeFalse();
});

test('a month without sales is null, never zero, and consolidated MC % is weighted', function () {
    $product = Product::factory()->create();
    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();

    sellForEvolution($account, $product, '2026-04-03', '100.00', '10.00');
    sellForEvolution($account, $product, '2026-04-20', '300.00', '90.00');
    sellForEvolution($account, $product, '2026-06-01', '200.00', '40.00');
    sellForEvolution($account, Product::factory()->create(), '2026-05-10', '100.00', '50.00');

    $evolution = app(MarginEvolution::class)->forProduct($product);

    expect(array_slice($evolution->consolidated, 9))->toBe(['0.2500', null, '0.2000'])
        ->and($evolution->hasSales())->toBeTrue();
});

test('separates one series per marketplace beside the consolidated one', function () {
    $product = Product::factory()->create();
    $mercadoLivre = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();
    $shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();

    sellForEvolution($mercadoLivre, $product, '2026-05-05', '100.00', '30.00');
    sellForEvolution($shopee, $product, '2026-05-06', '100.00', '10.00');
    sellForEvolution($shopee, $product, '2026-06-06', '100.00', '12.00');

    $evolution = app(MarginEvolution::class)->forProduct($product);

    expect(array_keys($evolution->byMarketplace))->toBe(['Mercado Livre', 'Shopee'])
        ->and(array_slice($evolution->byMarketplace['Mercado Livre'], 10))->toBe(['0.3000', null])
        ->and(array_slice($evolution->byMarketplace['Shopee'], 10))->toBe(['0.1000', '0.1200'])
        ->and(array_slice($evolution->consolidated, 10))->toBe(['0.2000', '0.1200']);
});

test('returns the target margin of each competence', function () {
    PricingParameter::factory()->create(['competence_month' => '2026-05-01', 'target_margin_rate' => '0.1500']);
    PricingParameter::factory()->create(['competence_month' => '2026-06-01', 'target_margin_rate' => '0.1800']);
    PricingParameter::factory()->create(['competence_month' => '2025-01-01', 'target_margin_rate' => '0.9900']);

    $evolution = app(MarginEvolution::class)->forProduct(Product::factory()->create(), 3, CarbonImmutable::parse('2026-06-30'));

    expect($evolution->months)->toHaveCount(3)
        ->and($evolution->targetMargins)->toBe([null, '0.1500', '0.1800']);
});
