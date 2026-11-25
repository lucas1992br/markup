<?php

use App\Services\Profitability\ContributionMarginCalculator;

test('computes tax, margin and margin rate of a known example', function () {
    $result = app(ContributionMarginCalculator::class)->forItem(
        grossAmount: '100.00',
        netAmount: '80.00',
        quantity: 1,
        unitCost: '30.00',
        packagingCost: '2.00',
        taxRate: '0.0600',
    );

    expect($result->taxAmount)->toBe('6.00')
        ->and($result->contributionMargin)->toBe('42.00')
        ->and($result->marginRate)->toBe('0.4200');
});

test('quantity multiplies the unit and packaging cost', function () {
    $result = app(ContributionMarginCalculator::class)->forItem(
        grossAmount: '200.00',
        netAmount: '160.00',
        quantity: 2,
        unitCost: '30.00',
        packagingCost: '2.00',
        taxRate: '0.0600',
    );

    expect($result->taxAmount)->toBe('12.00')
        ->and($result->contributionMargin)->toBe('84.00')
        ->and($result->marginRate)->toBe('0.4200');
});

test('rounds tax and margin half-up to 2 decimal places', function () {
    $result = app(ContributionMarginCalculator::class)->forItem(
        grossAmount: '33.33',
        netAmount: '27.77',
        quantity: 1,
        unitCost: '10.00',
        packagingCost: '1.11',
        taxRate: '0.0650',
    );

    expect($result->taxAmount)->toBe('2.17')
        ->and($result->contributionMargin)->toBe('14.49')
        ->and($result->marginRate)->toBe('0.4347');
});

test('order without revenue has no tax and margin equal to minus the return cost', function (string $status) {
    $result = app(ContributionMarginCalculator::class)->forItem(
        grossAmount: '100.00',
        netAmount: '80.00',
        quantity: 1,
        unitCost: '30.00',
        packagingCost: '2.00',
        taxRate: '0.0600',
        generatesRevenue: false,
        allocatedReturnCost: '15.00',
    );

    expect($result->taxAmount)->toBe('0.00')
        ->and($result->contributionMargin)->toBe('-15.00');
})->with(['cancelado', 'devolvido']);

test('margin rate is null when gross is zero', function () {
    $result = app(ContributionMarginCalculator::class)->forItem(
        grossAmount: '0.00',
        netAmount: '-3.00',
        quantity: 1,
        unitCost: '30.00',
        packagingCost: '2.00',
        taxRate: '0.0600',
    );

    expect($result->taxAmount)->toBe('0.00')
        ->and($result->contributionMargin)->toBe('-35.00')
        ->and($result->marginRate)->toBeNull();
});
