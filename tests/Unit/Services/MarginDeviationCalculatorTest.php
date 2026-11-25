<?php

use App\Models\Listing;
use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Pricing\MarginDeviation;
use App\Services\Pricing\MarginDeviationCalculator;
use App\Services\Pricing\SuggestedPrice;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->competence = CarbonImmutable::parse('2026-03-01');

    PricingParameter::factory()->create([
        'competence_month' => '2026-03-01',
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);

    $this->listing = Listing::factory()->create([
        'product_id' => Product::factory()->create(['replacement_cost' => '38.00', 'packaging_cost' => '2.00']),
        'current_price' => '100.00',
    ]);

    MarketplaceFee::factory()->for($this->listing->marketplaceAccount)->create([
        'commission_rate' => '0.1600',
        'fixed_fee' => '6.00',
        'average_shipping' => '12.00',
        'effective_from' => '2026-01-01',
    ]);
});

test('calculates the real margin and the deviation from the target margin', function () {
    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing, $this->competence);

    expect($deviation)
        ->cost->toBe('40.00')
        ->realMargin->toBe('0.1900')
        ->targetMargin->toBe('0.1500')
        ->deviation->toBe('0.0400')
        ->and($deviation->isBelowTarget())->toBeFalse()
        ->and($deviation->warning())->toBeNull()
        ->and($deviation->suggestedPrice->price)->toBe('131.82');
});

test('a price below the target gives a negative deviation', function () {
    $this->listing->update(['current_price' => '80.00']);

    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing, $this->competence);

    expect($deviation)
        ->realMargin->toBe('0.0900')
        ->deviation->toBe('-0.0600')
        ->and($deviation->isBelowTarget())->toBeTrue();
});

test('uses the kit cost from its components plus the kit packaging', function () {
    $component = Product::factory()->create(['replacement_cost' => '19.00']);
    $kit = Product::factory()->create(['is_kit' => true, 'packaging_cost' => '2.00']);
    $kit->components()->attach($component->id, ['quantity' => 2]);

    $this->listing->update(['product_id' => $kit->id]);

    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing->fresh(), $this->competence);

    expect($deviation)->cost->toBe('40.00')->deviation->toBe('0.0400');
});

test('a listing without current price returns a warning', function () {
    $this->listing->update(['current_price' => null]);

    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing, $this->competence);

    expect($deviation)
        ->realMargin->toBeNull()
        ->deviation->toBeNull()
        ->missingPrice->toBeTrue()
        ->and($deviation->warning())->toBe(MarginDeviation::MISSING_PRICE_MESSAGE);
});

test('a listing whose account has no fee returns a warning', function () {
    MarketplaceFee::query()->delete();

    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing, $this->competence);

    expect($deviation->deviation)->toBeNull()
        ->and($deviation->warning())->toBe(SuggestedPrice::MISSING_FEE_MESSAGE);
});

test('a competence without parameters returns a warning', function () {
    $deviation = app(MarginDeviationCalculator::class)->forListing($this->listing, CarbonImmutable::parse('2026-04-01'));

    expect($deviation->deviation)->toBeNull()
        ->and($deviation->warning())->toBe(SuggestedPrice::MISSING_PARAMETERS_MESSAGE);
});

test('forListings matches forListing for every listing', function () {
    $other = Listing::factory()->create(['current_price' => '50.00']);

    $deviations = app(MarginDeviationCalculator::class)->forListings([$this->listing, $other], $this->competence);

    expect($deviations)->toHaveCount(2)
        ->and($deviations[0]->deviation)->toBe('0.0400')
        ->and($deviations[1]->warning())->toBe(SuggestedPrice::MISSING_FEE_MESSAGE);
});
