<?php

use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Profitability\MatrixPoint;
use App\Services\Profitability\MatrixQuadrant;
use App\Services\Profitability\VolumeMarginMatrix;
use App\Services\Profitability\VolumeMarginMatrixResult;
use Carbon\CarbonImmutable;

/**
 * Sell the SKU in March/2026: the given units at 100,00 each with the given MC %.
 */
function sellForMatrix(MarketplaceAccount $account, string $sku, int $units, string $marginRate): void
{
    $gross = number_format(100 * $units, 2, '.', '');
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-15', 'gross_amount' => $gross]);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => $sku]))->create([
        'quantity' => $units,
        'unit_price' => '100.00',
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => number_format(100 * $units * (float) $marginRate, 2, '.', ''),
    ]);
}

function buildMarchMatrix(): VolumeMarginMatrixResult
{
    return app(VolumeMarginMatrix::class)->build(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'));
}

/**
 * @return array<string, MatrixQuadrant>
 */
function quadrantsBySku(VolumeMarginMatrixResult $matrix): array
{
    return $matrix->points->mapWithKeys(fn (MatrixPoint $point): array => [$point->line->sku => $point->quadrant])->all();
}

test('four SKUs fall one in each quadrant using the median units and the target margin of the final competence', function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'target_margin_rate' => '0.1500']);
    PricingParameter::factory()->create(['competence_month' => '2026-02-01', 'target_margin_rate' => '0.5000']);
    $account = MarketplaceAccount::factory()->create();

    sellForMatrix($account, 'PROTEGER', 10, '0.30');
    sellForMatrix($account, 'REVISAR', 10, '0.05');
    sellForMatrix($account, 'INVESTIR', 1, '0.30');
    sellForMatrix($account, 'AVALIAR', 1, '0.05');

    $matrix = buildMarchMatrix();

    expect(quadrantsBySku($matrix))->toBe([
        'PROTEGER' => MatrixQuadrant::Protect,
        'REVISAR' => MatrixQuadrant::ReviewPrice,
        'INVESTIR' => MatrixQuadrant::Invest,
        'AVALIAR' => MatrixQuadrant::Evaluate,
    ])
        ->and($matrix->volumeCut)->toBe('5.5')
        ->and($matrix->marginCut)->toBe('0.1500')
        ->and($matrix->isMarginCutMedian)->toBeFalse()
        ->and(array_map(fn ($points): int => $points->count(), $matrix->byQuadrant()))
        ->toBe(['protect' => 1, 'review_price' => 1, 'invest' => 1, 'evaluate' => 1]);
});

test('a SKU exactly on the cuts goes to the high quadrant', function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'target_margin_rate' => '0.2000']);
    $account = MarketplaceAccount::factory()->create();

    sellForMatrix($account, 'POUCO', 1, '0.10');
    sellForMatrix($account, 'NO-CORTE', 5, '0.20');
    sellForMatrix($account, 'MUITO', 9, '0.10');

    $matrix = buildMarchMatrix();

    expect($matrix->volumeCut)->toBe('5')
        ->and(quadrantsBySku($matrix)['NO-CORTE'])->toBe(MatrixQuadrant::Protect);
});

test('without pricing parameters uses the median MC % and flags it', function () {
    $account = MarketplaceAccount::factory()->create();

    sellForMatrix($account, 'A', 2, '0.10');
    sellForMatrix($account, 'B', 4, '0.20');
    sellForMatrix($account, 'C', 6, '0.40');

    $matrix = buildMarchMatrix();

    expect($matrix->isMarginCutMedian)->toBeTrue()
        ->and($matrix->marginCut)->toBe('0.2000')
        ->and(quadrantsBySku($matrix))->toBe([
            'C' => MatrixQuadrant::Protect,
            'B' => MatrixQuadrant::Protect,
            'A' => MatrixQuadrant::Evaluate,
        ]);
});

test('a period without sales returns no points', function () {
    $matrix = buildMarchMatrix();

    expect($matrix->isEmpty())->toBeTrue()
        ->and($matrix->volumeCut)->toBeNull();
});
