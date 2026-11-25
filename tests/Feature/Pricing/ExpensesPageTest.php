<?php

use App\Livewire\Pricing\Expenses\Index;
use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function expensesPage(string $competence = '2026-03'): Testable
{
    return Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('competence', $competence);
}

/**
 * @param  array<string, mixed>  $fields
 */
function submitExpenseForm(Testable $component, array $fields = []): Testable
{
    $component->call('create')->assertSet('expenseModal', true);

    foreach ([
        'expense_category_id' => ExpenseCategory::fromSlug(ExpenseCategory::RENT)->id,
        'description' => 'Aluguel do galpão',
        'amount' => '3.500,00',
        'is_recurring' => true,
        ...$fields,
    ] as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component->call('save');
}

test('financeiro creates an expense in the selected competence and the totals update', function () {
    FixedExpense::factory()->create([
        'competence_month' => '2026-03-01',
        'expense_category_id' => ExpenseCategory::fromSlug(ExpenseCategory::RENT)->id,
        'amount' => '500.00',
    ]);
    FixedExpense::factory()->create([
        'competence_month' => '2026-03-01',
        'expense_category_id' => ExpenseCategory::fromSlug(ExpenseCategory::ACCOUNTING)->id,
        'amount' => '800.00',
    ]);
    FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'amount' => '9999.00']);

    $component = expensesPage()->assertSet('total', '1300.00');

    submitExpenseForm($component)
        ->assertHasNoErrors()
        ->assertSet('expenseModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Despesa cadastrada.')
        ->assertSet('total', '4800.00')
        ->assertSee(['Aluguel do galpão', 'R$ 4.800,00', 'R$ 4.000,00', 'R$ 800,00']);

    $expense = FixedExpense::query()->where('description', 'Aluguel do galpão')->sole();

    expect($expense)
        ->competence_month->toDateString()->toBe('2026-03-01')
        ->amount->toBe('3500.00')
        ->is_recurring->toBeTrue()
        ->and($component->get('subtotals'))->toBe([
            ['category' => 'Aluguel', 'total' => '4000.00'],
            ['category' => 'Contabilidade', 'total' => '800.00'],
        ]);
});

test('amount must be greater than zero', function (string $amount) {
    submitExpenseForm(expensesPage(), ['amount' => $amount])
        ->assertHasErrors(['form.amount' => 'gt'])
        ->assertSet('expenseModal', true);

    expect(FixedExpense::query()->count())->toBe(0);
})->with(['0', '-10']);

test('category is required and must be active', function () {
    $inactive = ExpenseCategory::query()->create(['name' => 'Antiga', 'slug' => 'antiga', 'is_active' => false]);

    submitExpenseForm(expensesPage(), ['expense_category_id' => null])->assertHasErrors(['form.expense_category_id' => 'required']);
    submitExpenseForm(expensesPage(), ['expense_category_id' => $inactive->id])->assertHasErrors(['form.expense_category_id' => 'exists']);

    expect(FixedExpense::query()->count())->toBe(0);
});

test('copying recurring expenses creates them in the next month and reports how many', function () {
    FixedExpense::factory()->recurring()->count(2)->create(['competence_month' => '2026-03-01']);
    FixedExpense::factory()->create(['competence_month' => '2026-03-01']);

    $component = expensesPage()
        ->call('confirmCopyRecurring')
        ->assertDispatched('ts-ui:dialog')
        ->call('copyRecurring')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === '2 despesas copiadas para 04/2026.');

    expect(FixedExpense::query()->forCompetence(CarbonImmutable::parse('2026-04-01'))->count())->toBe(2);

    $component->call('copyRecurring')
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => str_starts_with($params['title'], 'Nenhuma despesa copiada'));

    expect(FixedExpense::query()->forCompetence(CarbonImmutable::parse('2026-04-01'))->count())->toBe(2);
});

test('an expense is edited and deleted', function () {
    $source = FixedExpense::factory()->recurring()->create(['competence_month' => '2026-03-01', 'amount' => '100.00']);
    $copy = FixedExpense::factory()->create(['competence_month' => '2026-04-01', 'copied_from_id' => $source->id, 'amount' => '100.00']);

    expensesPage('2026-04')
        ->call('edit', $copy->id)
        ->assertSet('form.amount', '100.00')
        ->set('form.amount', '150,25')
        ->call('save')
        ->assertHasNoErrors();

    expect($copy->fresh()->amount)->toBe('150.25');

    expensesPage()
        ->call('delete', $source->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Despesa excluída.');

    expect($source->fresh())->toBeNull()
        ->and($copy->fresh()->copied_from_id)->toBeNull();
});

test('financeiro opens the page', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('pricing.expenses.index'))
        ->assertOk()
        ->assertSee('Despesas fixas');
});

test('operacional receives 403 on the expenses page', function () {
    $operacional = User::factory()->operacional()->create();

    $this->actingAs($operacional)
        ->get(route('pricing.expenses.index'))
        ->assertForbidden();

    Livewire::actingAs($operacional)
        ->test(Index::class)
        ->assertForbidden();
});
