<?php

use App\Livewire\Profitability\Matrix;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-03-20 10:00:00');
});

/**
 * Sell the SKU in the current month: the given units at 100,00 each with the given MC %.
 */
function sellForMatrixPage(MarketplaceAccount $account, string $sku, int $units, float $marginRate): void
{
    $gross = number_format(100 * $units, 2, '.', '');
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-10', 'gross_amount' => $gross]);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => $sku]))->create([
        'quantity' => $units,
        'unit_price' => '100.00',
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => number_format(100 * $units * $marginRate, 2, '.', ''),
    ]);
}

test('renders the scatter plot with labelled cut lines and the list of SKUs by quadrant', function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'target_margin_rate' => '0.1500']);
    $account = MarketplaceAccount::factory()->create();

    sellForMatrixPage($account, 'PROTEGER', 10, 0.30);
    sellForMatrixPage($account, 'REVISAR', 10, 0.05);
    sellForMatrixPage($account, 'INVESTIR', 1, 0.30);
    sellForMatrixPage($account, 'AVALIAR', 1, 0.05);

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('profitability.matrix'))
        ->assertOk()
        ->assertSeeLivewire(Matrix::class)
        ->assertSeeHtml('data-test="scatter-plot"')
        ->assertSeeHtml('data-test="volume-cut-line"')
        ->assertSeeHtml('data-test="margin-cut-line"')
        ->assertSee(['5,5 un', '15,00%', 'margem desejada da competência'])
        ->assertSeeInOrder(['Proteger', 'PROTEGER', 'Revisar preço', 'REVISAR', 'Investir', 'INVESTIR', 'Avaliar', 'AVALIAR'])
        ->assertDontSeeHtml('data-test="median-margin-warning"');
});

test('flags the median margin cut when the final competence has no parameters', function () {
    $account = MarketplaceAccount::factory()->create();
    sellForMatrixPage($account, 'UNICO', 3, 0.20);

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Matrix::class)
        ->assertSeeHtml('data-test="median-margin-warning"')
        ->assertSee('mediana de MC %')
        ->assertSeeHtml('data-test="quadrant-protect"');
});

test('shows the empty state without sales in the period', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Matrix::class)
        ->assertSee('Nenhuma venda vinculada no período.')
        ->assertDontSeeHtml('data-test="scatter-plot"');
});

test('operacional receives 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('profitability.matrix'))
        ->assertForbidden();
});
