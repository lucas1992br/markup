<?php

use App\Livewire\Pricing\Parameters\Index;
use App\Models\FixedExpense;
use App\Models\Order;
use App\Models\PricingParameter;
use App\Models\User;
use App\Services\Pricing\PricingParameterService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function parametersPage(string $competence = '2026-03'): Testable
{
    return Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('competence', $competence);
}

function fillParameters(Testable $component): Testable
{
    return $component
        ->set('tax_percent', '6')
        ->set('other_variable_expense_percent', '2,5')
        ->set('target_margin_percent', '15');
}

test('saves the parameters with the calculated DF% and shows its basis', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'amount' => '10000.00']);
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '100000.00']);

    fillParameters(parametersPage())
        ->assertSeeHtml('data-test="rate-basis"')
        ->assertSee(['10,00%', 'R$ 10.000,00', 'R$ 100.000,00', '02/2026'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Parâmetros cadastrados.')
        ->assertDontSeeHtml('data-test="manual-rate-badge"');

    expect(PricingParameter::query()->sole())
        ->competence_month->toDateString()->toBe('2026-03-01')
        ->fixed_expense_rate->toBe('0.1000')
        ->is_fixed_expense_rate_manual->toBeFalse()
        ->tax_rate->toBe('0.0600')
        ->other_variable_expense_rate->toBe('0.0250')
        ->target_margin_rate->toBe('0.1500');
});

test('manual DF% is indicated on screen', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'amount' => '10000.00']);
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '100000.00']);

    fillParameters(parametersPage())
        ->set('is_fixed_expense_rate_manual', true)
        ->set('manual_fixed_expense_percent', '12,5')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="manual-rate-badge"');

    expect(PricingParameter::query()->sole())
        ->fixed_expense_rate->toBe('0.1250')
        ->calculated_fixed_expense_rate->toBe('0.1000');
});

test('without history the manual DF% is required and a warning is shown', function () {
    FixedExpense::factory()->create(['competence_month' => '2026-03-01', 'amount' => '10000.00']);

    fillParameters(parametersPage())
        ->assertSee(PricingParameterService::NO_HISTORY_MESSAGE)
        ->assertSet('is_fixed_expense_rate_manual', true)
        ->call('save')
        ->assertHasErrors(['manual_fixed_expense_percent']);

    expect(PricingParameter::query()->count())->toBe(0);
});

test('percentages outside 0–100 are rejected', function () {
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '100000.00']);

    fillParameters(parametersPage())
        ->set('tax_percent', '120')
        ->call('save')
        ->assertHasErrors(['tax_percent']);

    expect(PricingParameter::query()->count())->toBe(0);
});

test('selecting a registered competence loads its parameters', function () {
    PricingParameter::factory()->create([
        'competence_month' => '2026-01-01',
        'tax_rate' => '0.0650',
        'other_variable_expense_rate' => '0.0000',
        'target_margin_rate' => '0.2000',
        'is_fixed_expense_rate_manual' => true,
        'fixed_expense_rate' => '0.0800',
    ]);

    parametersPage()
        ->assertSee('01/2026')
        ->call('selectCompetence', '2026-01')
        ->assertSet('competence', '2026-01')
        ->assertSet('tax_percent', '6.5')
        ->assertSet('other_variable_expense_percent', '0')
        ->assertSet('target_margin_percent', '20')
        ->assertSet('is_fixed_expense_rate_manual', true)
        ->assertSet('manual_fixed_expense_percent', '8');
});

test('operacional receives 403 on the parameters page', function () {
    $operacional = User::factory()->operacional()->create();

    $this->actingAs($operacional)
        ->get(route('pricing.parameters.index'))
        ->assertForbidden();

    Livewire::actingAs($operacional)
        ->test(Index::class)
        ->assertForbidden();
});

test('financeiro opens the page', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('pricing.parameters.index'))
        ->assertOk()
        ->assertSee('Parâmetros de precificação');
});
