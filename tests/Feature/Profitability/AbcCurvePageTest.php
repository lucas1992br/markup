<?php

use App\Livewire\Profitability\AbcCurve;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-03-20 10:00:00');
});

/**
 * Sell the SKU once in the current month with the given MC.
 */
function sellForAbcPage(MarketplaceAccount $account, string $sku, string $margin): void
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-10', 'gross_amount' => '1000.00']);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => $sku]))->create([
        'quantity' => 1,
        'unit_price' => '1000.00',
        'gross_amount' => '1000.00',
        'net_amount' => '1000.00',
        'contribution_margin' => $margin,
    ]);
}

test('shows each SKU with its expected class, shares and the class summary', function () {
    $account = MarketplaceAccount::factory()->create();
    sellForAbcPage($account, 'ALTA', '800.00');
    sellForAbcPage($account, 'MEDIA', '150.00');
    sellForAbcPage($account, 'BAIXA', '50.00');
    sellForAbcPage($account, 'PREJUIZO', '-20.00');

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('profitability.abc'))
        ->assertOk()
        ->assertSeeLivewire(AbcCurve::class)
        ->assertSeeHtml('data-test="abc-row-ALTA" data-class="A"')
        ->assertSeeHtml('data-test="abc-row-MEDIA" data-class="B"')
        ->assertSeeHtml('data-test="abc-row-BAIXA" data-class="C"')
        ->assertSeeHtml('data-test="abc-row-PREJUIZO" data-class="C"')
        ->assertSeeHtml('data-test="negative-margin"')
        ->assertSee(['R$ 800,00', '80,00%', '95,00%', '100,00%', '-R$ 20,00'])
        ->assertSeeInOrder(['Classe A', '1 SKU', 'Classe B', '1 SKU', 'Classe C', '2 SKUs']);
});

test('shows the empty state without sales in the period', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(AbcCurve::class)
        ->assertSee('Nenhuma venda vinculada no período.')
        ->assertDontSeeHtml('data-test="abc-table"');
});

test('operacional receives 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('profitability.abc'))
        ->assertForbidden();
});
