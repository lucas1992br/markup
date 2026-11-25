<?php

use App\Livewire\Profitability\Evolution;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
});

/**
 * Sell the product on the account on the given date.
 */
function sellForEvolutionPage(MarketplaceAccount $account, Product $product, string $soldAt, string $gross, string $margin): void
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => $soldAt, 'gross_amount' => $gross]);

    OrderItem::factory()->for($order)->forProduct($product)->create([
        'quantity' => 1,
        'unit_price' => $gross,
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => $margin,
    ]);
}

test('renders the monthly series of the selected SKU with gaps and the target margin', function () {
    $product = Product::factory()->create(['sku' => 'LUMI-01']);
    $mercadoLivre = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();
    $shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();
    PricingParameter::factory()->create(['competence_month' => '2026-06-01', 'target_margin_rate' => '0.1800']);

    sellForEvolutionPage($mercadoLivre, $product, '2026-04-10', '100.00', '25.00');
    sellForEvolutionPage($shopee, $product, '2026-06-02', '100.00', '12.00');

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('profitability.evolution', ['product' => $product->id]))
        ->assertOk()
        ->assertSeeLivewire(Evolution::class)
        ->assertSeeHtml('data-test="evolution-chart"')
        ->assertSee(['Mercado Livre', 'Shopee', 'Consolidado', 'Margem desejada', '04/2026', '25,00%', '12,00%', '18,00%']);

    $component = Livewire::actingAs(User::factory()->financeiro()->create())
        ->withQueryParams(['product' => $product->id])
        ->test(Evolution::class);

    $series = collect($component->instance()->chart['series'])->keyBy('name');

    expect($component->instance()->chart['labels'])->toHaveCount(12)
        ->and(array_slice($series['Consolidado']['data'], 9))->toBe([25.0, null, 12.0])
        ->and(array_slice($series['Mercado Livre']['data'], 9))->toBe([25.0, null, null])
        ->and(array_slice($series['Margem desejada']['data'], 9))->toBe([null, null, 18.0]);
});

test('shows the empty state without a selected SKU', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Evolution::class)
        ->assertSee('Selecione um SKU para ver a evolução da margem.')
        ->assertDontSeeHtml('data-test="evolution-chart"');
});

test('operacional receives 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('profitability.evolution'))
        ->assertForbidden();
});
