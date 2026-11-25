<?php

use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Services\Pricing\SuggestedPrice;
use App\Services\Pricing\SuggestedPriceCalculator;

beforeEach(function () {
    $this->parameters = PricingParameter::factory()->make([
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);

    $this->fee = MarketplaceFee::factory()->make([
        'commission_rate' => '0.1600',
        'fixed_fee' => '6.00',
        'average_shipping' => '12.00',
    ]);
});

test('divides cost, packaging, fixed fee and shipping by the account divisor', function () {
    $suggested = app(SuggestedPriceCalculator::class)->forAccount('30.00', '2.00', $this->parameters, $this->fee);

    expect($suggested)
        ->price->toBe('113.64')
        ->divisor->toBe('0.4400')
        ->infeasible->toBeFalse()
        ->missingFee->toBeFalse()
        ->missingParameters->toBeFalse()
        ->and($suggested->warning())->toBeNull();
});

test('marks the combination as infeasible when the divisor is not positive', function () {
    $this->fee->commission_rate = '0.7000';

    $suggested = app(SuggestedPriceCalculator::class)->forAccount('30.00', '2.00', $this->parameters, $this->fee);

    expect($suggested)
        ->price->toBeNull()
        ->infeasible->toBeTrue()
        ->and($suggested->warning())->toBe(SuggestedPrice::INFEASIBLE_MESSAGE);
});

test('flags a missing fee', function () {
    $suggested = app(SuggestedPriceCalculator::class)->forAccount('30.00', '2.00', $this->parameters, null);

    expect($suggested)
        ->price->toBeNull()
        ->missingFee->toBeTrue()
        ->missingParameters->toBeFalse()
        ->and($suggested->warning())->toBe(SuggestedPrice::MISSING_FEE_MESSAGE);
});

test('flags missing parameters', function () {
    $suggested = app(SuggestedPriceCalculator::class)->forAccount('30.00', '2.00', null, $this->fee);

    expect($suggested)
        ->price->toBeNull()
        ->missingParameters->toBeTrue()
        ->and($suggested->warning())->toBe(SuggestedPrice::MISSING_PARAMETERS_MESSAGE);
});
