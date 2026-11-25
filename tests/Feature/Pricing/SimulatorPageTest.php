<?php

use App\Livewire\Pricing\Simulator;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function simulatorPage(string $competence = '2026-03'): Testable
{
    return Livewire::actingAs(User::factory()->financeiro()->create())
        ->withQueryParams(['competence' => $competence])
        ->test(Simulator::class);
}

beforeEach(function () {
    PricingParameter::factory()->create([
        'competence_month' => '2026-03-01',
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);

    $this->product = Product::factory()->create(['replacement_cost' => '30.00', 'packaging_cost' => '2.00']);

    $this->account = MarketplaceAccount::factory()->create(['store_name' => 'Loja com taxa']);
    MarketplaceFee::factory()->for($this->account)->create([
        'commission_rate' => '0.1600',
        'fixed_fee' => '6.00',
        'average_shipping' => '12.00',
        'effective_from' => '2026-01-01',
    ]);
});

test('product with parameters and fees shows the markup and the expected price per account', function () {
    simulatorPage()
        ->set('product', $this->product->id)
        ->assertSet('cost', '30.00')
        ->assertSet('packaging', '2.00')
        ->assertSeeHtml('data-test="markup"')
        ->assertSee(['0,6000', '1,6667', 'R$ 50,00', 'R$ 113,64', 'Loja com taxa']);
});

test('recalculates live when a free cost is typed', function () {
    simulatorPage()
        ->set('product', $this->product->id)
        ->set('cost', '60,00')
        ->assertSet('product', null)
        ->assertSee(['R$ 100,00', 'R$ 181,82']);
});

test('an account without fees shows a warning instead of the price', function () {
    MarketplaceAccount::factory()->create(['store_name' => 'Loja sem taxa']);

    simulatorPage()
        ->set('product', $this->product->id)
        ->assertSee(['Loja sem taxa', 'Conta sem taxa cadastrada', 'R$ 113,64']);
});

test('inactive accounts are left out', function () {
    MarketplaceAccount::factory()->create(['store_name' => 'Loja inativa', 'is_active' => false]);

    simulatorPage()
        ->set('product', $this->product->id)
        ->assertDontSee('Loja inativa');
});

test('an infeasible combination shows a warning instead of the price', function () {
    $this->account->fees()->update(['commission_rate' => '0.7000']);

    simulatorPage()
        ->set('product', $this->product->id)
        ->assertSee('Combinação inviável')
        ->assertDontSee('R$ 113,64');
});

test('a competence without parameters shows a warning with a link to the parameters page', function () {
    simulatorPage('2026-04')
        ->set('product', $this->product->id)
        ->assertSeeHtml('data-test="missing-parameters-warning"')
        ->assertSeeHtml('data-test="parameters-link"')
        ->assertSee(['Competência sem parâmetros', '/parametros?competence=2026-04'])
        ->assertDontSeeHtml('data-test="markup"');
});

test('changing the competence recalculates with its parameters', function () {
    simulatorPage('2026-04')
        ->set('product', $this->product->id)
        ->assertDontSee('R$ 113,64')
        ->set('competence', '2026-03')
        ->assertSee('R$ 113,64');
});

test('the competence defaults to the current month', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Simulator::class)
        ->assertSet('competence', now()->format('Y-m'));
});

test('operacional receives 403 on the simulator', function () {
    $operacional = User::factory()->operacional()->create();

    $this->actingAs($operacional)
        ->get(route('pricing.simulator'))
        ->assertForbidden();

    Livewire::actingAs($operacional)
        ->test(Simulator::class)
        ->assertForbidden();
});

test('financeiro opens the simulator', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('pricing.simulator'))
        ->assertOk()
        ->assertSee('Simulador de preço');
});
