<?php

use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Models\PricingParameter;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * @param  array<string, mixed>  $attributes
 */
function pricingExpense(array $attributes = []): FixedExpense
{
    return FixedExpense::create([
        'competence_month' => '2026-11-01',
        'expense_category_id' => ExpenseCategory::fromSlug(ExpenseCategory::RENT)->id,
        'description' => 'Aluguel do galpão',
        'amount' => '3500.00',
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function pricingParameter(array $attributes = []): PricingParameter
{
    return PricingParameter::create([
        'competence_month' => '2026-11-01',
        'fixed_expense_rate' => '0.1200',
        'tax_rate' => '0.0600',
        'target_margin_rate' => '0.1500',
        ...$attributes,
    ]);
}

test('competence month is normalized to the first day of the month on save', function (mixed $competence) {
    $expense = pricingExpense(['competence_month' => $competence]);
    $parameter = pricingParameter(['competence_month' => $competence]);

    expect($expense->fresh()->competence_month->toDateString())->toBe('2026-11-01')
        ->and($parameter->fresh()->competence_month->toDateString())->toBe('2026-11-01')
        ->and(FixedExpense::query()->toBase()->value('competence_month'))->toBe('2026-11-01');
})->with([
    'string' => '2026-11-17',
    'carbon' => fn () => Carbon::parse('2026-11-30 18:45:00'),
]);

test('copiedFrom and copies link recurring expenses across competences', function () {
    $original = pricingExpense(['is_recurring' => true]);
    $copy = pricingExpense(['competence_month' => '2026-12-01', 'is_recurring' => true, 'copied_from_id' => $original->id]);

    expect($copy->copiedFrom->is($original))->toBeTrue()
        ->and($original->copies->pluck('id')->all())->toBe([$copy->id])
        ->and($original->copiedFrom)->toBeNull()
        ->and($copy->expenseCategory->slug)->toBe(ExpenseCategory::RENT);
});

test('fixed expenses are filtered by competence', function () {
    $november = pricingExpense();
    pricingExpense(['competence_month' => '2026-12-01']);

    expect(FixedExpense::forCompetence(Carbon::parse('2026-11-25'))->pluck('id')->all())->toBe([$november->id]);
});

test('PricingParameter forCompetence returns the record of the month', function () {
    $october = pricingParameter(['competence_month' => '2026-10-01']);
    $november = pricingParameter(['competence_month' => '2026-11-01']);

    expect(PricingParameter::forCompetence(Carbon::parse('2026-11-17'))->sole()->is($november))->toBeTrue()
        ->and(PricingParameter::findForCompetence(Carbon::parse('2026-10-31'))->is($october))->toBeTrue()
        ->and(PricingParameter::findForCompetence(Carbon::parse('2026-12-01')))->toBeNull();
});

test('pricing parameter rates are cast with four decimals', function () {
    $parameter = pricingParameter(['tax_rate' => '0.06'])->fresh();

    expect($parameter->tax_rate)->toBe('0.0600')
        ->and($parameter->other_variable_expense_rate)->toBe('0.0000')
        ->and($parameter->is_fixed_expense_rate_manual)->toBeFalse();
});

test('pricing changes are audited with only the changed fields', function () {
    $expense = pricingExpense();
    $parameter = pricingParameter();

    $expense->update(['amount' => '3600.00']);
    $parameter->update(['tax_rate' => '0.0650']);

    expect(Activity::query()->forSubject($expense)->forEvent('updated')->sole()->attribute_changes->toArray())
        ->toBe(['attributes' => ['amount' => '3600.00'], 'old' => ['amount' => '3500.00']])
        ->and(Activity::query()->forSubject($parameter)->forEvent('updated')->sole()->attribute_changes->toArray())
        ->toBe(['attributes' => ['tax_rate' => '0.0650'], 'old' => ['tax_rate' => '0.0600']]);
});
