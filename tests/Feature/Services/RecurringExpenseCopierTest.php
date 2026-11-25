<?php

use App\Models\FixedExpense;
use App\Services\Pricing\RecurringExpenseCopier;
use Carbon\CarbonImmutable;

test('copies only the recurring expenses into the next competence', function () {
    $rent = FixedExpense::factory()->recurring()->create(['competence_month' => '2026-03-01', 'description' => 'Aluguel', 'amount' => '3000.00']);
    $software = FixedExpense::factory()->recurring()->create(['competence_month' => '2026-03-01', 'amount' => '250.50']);
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'is_recurring' => false]);

    $copied = app(RecurringExpenseCopier::class)->copyToNextMonth(CarbonImmutable::parse('2026-03-20'));

    $copies = FixedExpense::query()->forCompetence(CarbonImmutable::parse('2026-04-01'))->orderBy('id')->get();

    expect($copied)->toBe(2)
        ->and($copies)->toHaveCount(2)
        ->and($copies->pluck('copied_from_id')->all())->toBe([$rent->id, $software->id])
        ->and($copies[0])
        ->description->toBe('Aluguel')
        ->amount->toBe('3000.00')
        ->expense_category_id->toBe($rent->expense_category_id)
        ->is_recurring->toBeTrue()
        ->and($copies[1]->amount)->toBe('250.50');
});

test('running twice does not duplicate the copies', function () {
    FixedExpense::factory()->recurring()->count(2)->create(['competence_month' => '2026-03-01']);
    $copier = app(RecurringExpenseCopier::class);

    $first = $copier->copyToNextMonth(CarbonImmutable::parse('2026-03-01'));
    $second = $copier->copyToNextMonth(CarbonImmutable::parse('2026-03-01'));

    expect($first)->toBe(2)
        ->and($second)->toBe(0)
        ->and(FixedExpense::query()->forCompetence(CarbonImmutable::parse('2026-04-01'))->count())->toBe(2);
});

test('december is copied into january of the following year', function () {
    $expense = FixedExpense::factory()->recurring()->create(['competence_month' => '2026-12-01']);

    $copied = app(RecurringExpenseCopier::class)->copyToNextMonth(CarbonImmutable::parse('2026-12-31'));

    expect($copied)->toBe(1)
        ->and(FixedExpense::query()->where('copied_from_id', $expense->id)->sole()->competence_month->toDateString())->toBe('2027-01-01');
});
