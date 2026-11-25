<?php

use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Profitability\AbcClass;
use App\Services\Profitability\AbcCurve;
use App\Services\Profitability\AbcCurveItem;
use Carbon\CarbonImmutable;

/**
 * Sell the SKU once in March/2026 with the given gross amount and MC.
 */
function sellForAbc(MarketplaceAccount $account, string $sku, string $gross, string $margin): void
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-10', 'gross_amount' => $gross]);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => $sku]))->create([
        'quantity' => 1,
        'unit_price' => $gross,
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => $margin,
    ]);
}

/**
 * Classify March/2026 and key the items by SKU.
 *
 * @return array<string, AbcCurveItem>
 */
function abcItemsBySku(): array
{
    return app(AbcCurve::class)
        ->classify(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'))
        ->items
        ->keyBy(fn (AbcCurveItem $item): string => $item->line->sku)
        ->all();
}

test('SKUs with MC 800, 150 and 50 are A, B and C with share and accumulated share', function () {
    $account = MarketplaceAccount::factory()->create();
    sellForAbc($account, 'BAIXA', '100.00', '50.00');
    sellForAbc($account, 'ALTA', '1000.00', '800.00');
    sellForAbc($account, 'MEDIA', '300.00', '150.00');

    $result = app(AbcCurve::class)->classify(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'));

    expect($result->items->map(fn (AbcCurveItem $item): array => [$item->line->sku, $item->class, $item->share, $item->cumulativeShare])->all())
        ->toBe([
            ['ALTA', AbcClass::A, '0.8000', '0.8000'],
            ['MEDIA', AbcClass::B, '0.1500', '0.9500'],
            ['BAIXA', AbcClass::C, '0.0500', '1.0000'],
        ])
        ->and($result->contributionMarginTotal)->toBe('1000.00')
        ->and($result->classCounts())->toBe(['A' => 1, 'B' => 1, 'C' => 1]);
});

test('classifies by MC total, never by gross amount', function () {
    $account = MarketplaceAccount::factory()->create();
    sellForAbc($account, 'FATURA-MUITO', '5000.00', '50.00');
    sellForAbc($account, 'MARGEM-ALTA', '1000.00', '800.00');
    sellForAbc($account, 'MARGEM-MEDIA', '300.00', '150.00');

    $items = abcItemsBySku();

    expect($items['MARGEM-ALTA']->class)->toBe(AbcClass::A)
        ->and($items['FATURA-MUITO']->class)->toBe(AbcClass::C);
});

test('a SKU with negative MC total is always C and flagged', function () {
    $account = MarketplaceAccount::factory()->create();
    sellForAbc($account, 'POSITIVO', '100.00', '100.00');
    sellForAbc($account, 'PREJUIZO', '500.00', '-30.00');

    $items = abcItemsBySku();

    expect($items['PREJUIZO']->class)->toBe(AbcClass::C)
        ->and($items['PREJUIZO']->isNegativeMargin)->toBeTrue()
        ->and($items['PREJUIZO']->share)->toBe('-0.3000')
        ->and($items['POSITIVO']->class)->toBe(AbcClass::A)
        ->and($items['POSITIVO']->isNegativeMargin)->toBeFalse();
});

test('band limits come from the profitability config', function () {
    config(['profitability.abc' => ['a' => 0.50, 'b' => 0.90]]);

    $account = MarketplaceAccount::factory()->create();
    sellForAbc($account, 'PRIMEIRO', '100.00', '60.00');
    sellForAbc($account, 'SEGUNDO', '100.00', '30.00');
    sellForAbc($account, 'TERCEIRO', '100.00', '10.00');

    $items = abcItemsBySku();

    expect($items['PRIMEIRO']->class)->toBe(AbcClass::A)
        ->and($items['SEGUNDO']->class)->toBe(AbcClass::B)
        ->and($items['TERCEIRO']->class)->toBe(AbcClass::C);
});
