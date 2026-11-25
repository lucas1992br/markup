<?php

use App\Models\FixedExpense;
use App\Models\Order;
use App\Services\Pricing\FixedExpenseRateCalculator;
use Carbon\CarbonImmutable;

function revenueIn(string $soldAt, string $grossAmount): Order
{
    return Order::factory()->create(['sold_at' => $soldAt, 'gross_amount' => $grossAmount]);
}

test('expenses of 10.000 over an average revenue of 100.000 in 3 months give 0.1000', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'amount' => '6000.00']);
    FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'amount' => '4000.00']);
    revenueIn('2026-01-10', '100000.00');
    revenueIn('2026-02-10', '60000.00');
    revenueIn('2026-02-20', '40000.00');
    revenueIn('2026-03-31', '100000.00');

    $calculator = app(FixedExpenseRateCalculator::class);
    $basis = $calculator->basis(CarbonImmutable::parse('2026-04-01'));

    expect($calculator->calculate(CarbonImmutable::parse('2026-04-15')))->toBe('0.1000')
        ->and($basis->totalExpenses)->toBe('10000.00')
        ->and($basis->averageRevenue)->toBe('100000.00')
        ->and(array_map(fn (CarbonImmutable $month): string => $month->format('Y-m'), $basis->monthsUsed))
        ->toBe(['2026-03', '2026-02', '2026-01']);
});

test('without any previous month with revenue the rate is null', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'amount' => '10000.00']);
    revenueIn('2026-04-10', '50000.00');

    $basis = app(FixedExpenseRateCalculator::class)->basis(CarbonImmutable::parse('2026-04-01'));

    expect($basis->rate)->toBeNull()
        ->and($basis->isAvailable())->toBeFalse()
        ->and($basis->averageRevenue)->toBeNull()
        ->and($basis->monthsUsed)->toBe([])
        ->and($basis->totalExpenses)->toBe('10000.00');
});

test('canceled and returned orders do not count as revenue', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'amount' => '10000.00']);
    revenueIn('2026-03-10', '100000.00');
    Order::factory()->canceled()->create(['sold_at' => '2026-03-11', 'gross_amount' => '50000.00']);
    Order::factory()->returned()->create(['sold_at' => '2026-02-11', 'gross_amount' => '50000.00']);

    $basis = app(FixedExpenseRateCalculator::class)->basis(CarbonImmutable::parse('2026-04-01'));

    expect($basis->rate)->toBe('0.1000')
        ->and($basis->monthsUsed)->toHaveCount(1);
});

test('the window is limited to the 6 previous months', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-09-01', 'amount' => '10000.00']);

    foreach (range(1, 6) as $month) {
        revenueIn(sprintf('2026-%02d-15', $month + 2), '100000.00');
    }
    revenueIn('2026-02-15', '900000.00');
    revenueIn('2026-01-15', '900000.00');

    $basis = app(FixedExpenseRateCalculator::class)->basis(CarbonImmutable::parse('2026-09-01'));

    expect($basis->rate)->toBe('0.1000')
        ->and($basis->monthsUsed)->toHaveCount(6)
        ->and($basis->windowMonths)->toBe(6);
});

test('the window follows the pricing configuration', function () {
    config(['pricing.fixed_expense_rate_window_months' => 3]);
    FixedExpense::factory()->create(['competence_month' => '2026-09-01', 'amount' => '10000.00']);
    revenueIn('2026-08-15', '100000.00');
    revenueIn('2026-05-15', '900000.00');

    expect(app(FixedExpenseRateCalculator::class)->calculate(CarbonImmutable::parse('2026-09-01')))->toBe('0.1000');
});
