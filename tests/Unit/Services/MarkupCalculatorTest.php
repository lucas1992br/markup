<?php

use App\Models\PricingParameter;
use App\Services\Pricing\InfeasiblePricingException;
use App\Services\Pricing\MarkupCalculator;

test('calculates divisor, multiplier and base price from the competence parameters', function () {
    $parameters = PricingParameter::factory()->make([
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);

    $markup = app(MarkupCalculator::class)->calculate('30.00', $parameters);

    expect($markup)
        ->divisor->toBe('0.6000')
        ->multiplier->toBe('1.6667')
        ->basePrice->toBe('50.00');
});

test('DV% is the sum of the tax rate and the other variable expenses rate', function () {
    $parameters = PricingParameter::factory()->make(['tax_rate' => '0.0600', 'other_variable_expense_rate' => '0.0250']);

    expect(MarkupCalculator::variableExpenseRate($parameters))->toBe('0.0850');
});

test('throws when the rates add up to 100% or more', function (string $targetMarginRate) {
    app(MarkupCalculator::class)->forRates('30.00', '0.4000', '0.2000', $targetMarginRate);
})->throws(InfeasiblePricingException::class)->with(['exactly 100%' => '0.4000', 'above 100%' => '0.5000']);
