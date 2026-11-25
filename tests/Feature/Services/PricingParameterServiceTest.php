<?php

use App\Models\FixedExpense;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Pricing\PricingParameterService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Fixed expenses of 10.000 in 03/2026 and 100.000 of revenue in 02/2026 → calculated DF% 0.1000.
 */
function marchWithRevenueHistory(): void
{
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'amount' => '10000.00']);
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '100000.00']);
}

/**
 * Linked item sold on 15/03/2026: 100,00 gross, 80,00 net, cost 30,00 + packaging 2,00, still without tax and margin.
 */
function linkedMarchItemWaitingParameters(): OrderItem
{
    return OrderItem::factory()
        ->for(Order::factory()->create(['sold_at' => '2026-03-15']))
        ->forProduct(Product::factory()->create())
        ->create([
            'quantity' => 1,
            'unit_price' => '100.00',
            'gross_amount' => '100.00',
            'allocated_fees' => '15.00',
            'allocated_shipping' => '5.00',
            'allocated_discounts' => '0.00',
            'net_amount' => '80.00',
            'unit_cost' => '30.00',
            'packaging_cost' => '2.00',
            'tax_amount' => null,
            'contribution_margin' => null,
        ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function pricingData(array $overrides = []): array
{
    return [
        'is_fixed_expense_rate_manual' => false,
        'manual_fixed_expense_percent' => null,
        'tax_percent' => '6',
        'other_variable_expense_percent' => '2.5',
        'target_margin_percent' => '15',
        ...$overrides,
    ];
}

test('saving without override uses the calculated DF% and stores percentages as fractions', function () {
    marchWithRevenueHistory();

    $parameters = app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-20'), pricingData());

    expect($parameters->fresh())
        ->competence_month->toDateString()->toBe('2026-03-01')
        ->fixed_expense_rate->toBe('0.1000')
        ->calculated_fixed_expense_rate->toBe('0.1000')
        ->is_fixed_expense_rate_manual->toBeFalse()
        ->tax_rate->toBe('0.0600')
        ->other_variable_expense_rate->toBe('0.0250')
        ->target_margin_rate->toBe('0.1500');
});

test('saving with override uses the manual DF% and keeps the calculated one', function () {
    marchWithRevenueHistory();

    $parameters = app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-01'), pricingData([
        'is_fixed_expense_rate_manual' => true,
        'manual_fixed_expense_percent' => '12.5',
    ]));

    expect($parameters->fresh())
        ->fixed_expense_rate->toBe('0.1250')
        ->calculated_fixed_expense_rate->toBe('0.1000')
        ->is_fixed_expense_rate_manual->toBeTrue();
});

test('without revenue history and without a manual DF% saving fails', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'amount' => '10000.00']);

    expect(fn () => app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-01'), pricingData()))
        ->toThrow(ValidationException::class, PricingParameterService::NO_HISTORY_MESSAGE);

    expect(PricingParameter::query()->count())->toBe(0);
});

test('without revenue history the manual DF% is accepted', function () {
    $parameters = app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-01'), pricingData([
        'manual_fixed_expense_percent' => '8',
    ]));

    expect($parameters->fresh())
        ->fixed_expense_rate->toBe('0.0800')
        ->calculated_fixed_expense_rate->toBeNull()
        ->is_fixed_expense_rate_manual->toBeTrue();
});

test('percentages outside 0–100 are rejected', function (string $field, string $value) {
    marchWithRevenueHistory();

    expect(fn () => app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-01'), pricingData([$field => $value])))
        ->toThrow(ValidationException::class);

    expect(PricingParameter::query()->count())->toBe(0);
})->with([
    ['tax_percent', '101'],
    ['other_variable_expense_percent', '-1'],
    ['target_margin_percent', '150'],
]);

test('creating the parameters fills the margin of the items waiting for parameters', function () {
    marchWithRevenueHistory();
    $item = linkedMarchItemWaitingParameters();

    app(PricingParameterService::class)->save(CarbonImmutable::parse('2026-03-01'), pricingData());

    expect($item->fresh())
        ->tax_amount->toBe('6.00')
        ->contribution_margin->toBe('42.00');
});

test('changing the tax rate recalculates tax and margin of the competence items', function () {
    marchWithRevenueHistory();
    $item = linkedMarchItemWaitingParameters();
    $service = app(PricingParameterService::class);
    $service->save(CarbonImmutable::parse('2026-03-01'), pricingData());

    $service->save(CarbonImmutable::parse('2026-03-01'), pricingData(['tax_percent' => '10']));

    expect(PricingParameter::query()->sole()->tax_rate)->toBe('0.1000')
        ->and($item->fresh())
        ->tax_amount->toBe('10.00')
        ->contribution_margin->toBe('38.00');
});

test('keeping the tax rate does not recalculate the items', function () {
    marchWithRevenueHistory();
    $item = linkedMarchItemWaitingParameters();
    $service = app(PricingParameterService::class);
    $service->save(CarbonImmutable::parse('2026-03-01'), pricingData());
    $item->refresh()->update(['contribution_margin' => '1.00']);

    $service->save(CarbonImmutable::parse('2026-03-01'), pricingData(['target_margin_percent' => '20']));

    expect($item->fresh()->contribution_margin)->toBe('1.00');
});
