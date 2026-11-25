<?php

use App\Livewire\Dashboard;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-03-20 10:00:00');
});

test('financeiro sees the cards with the values of the current month', function () {
    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();
    $order = Order::factory()->forAccount($account)->create([
        'sold_at' => '2026-03-05',
        'gross_amount' => '1234.56',
        'fees' => '0.00',
        'seller_shipping' => '0.00',
        'expected_net_amount' => '1000.10',
    ]);
    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => 'TOP-SKU']))->create([
        'quantity' => 2,
        'unit_price' => '617.28',
        'gross_amount' => '1234.56',
        'net_amount' => '1000.10',
        'contribution_margin' => '321.00',
    ]);
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '777.77']);

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeLivewire(Dashboard::class)
        ->assertSee(['R$ 1.234,56', 'R$ 1.000,10', 'R$ 321,00', 'TOP-SKU', '26,00%'])
        ->assertSeeHtml('data-test="chart-margin-by-marketplace"')
        ->assertSeeHtml(route('pricing.deviation', ['competence' => '2026-03', 'onlyBelowTarget' => 1]))
        ->assertSeeHtml(route('unlinked-skus.index'))
        ->assertDontSee('R$ 777,77');
});

test('selecting another month shows its values', function () {
    Order::factory()->create(['sold_at' => '2026-02-10', 'gross_amount' => '777.77', 'fees' => '0.00', 'seller_shipping' => '0.00', 'expected_net_amount' => '700.00']);

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Dashboard::class)
        ->assertDontSee('R$ 777,77')
        ->set('competence', '2026-02')
        ->assertSee(['R$ 777,77', 'R$ 700,00']);
});

test('a month without sales renders R$ 0,00 and empty states without errors', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee(['R$ 0,00', 'Sem vendas com MC calculada no mês.', 'Nenhuma venda vinculada no mês.'])
        ->assertDontSeeHtml('data-test="chart-margin-by-marketplace"');
});

test('operacional receives 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('dashboard'))
        ->assertForbidden();
});
