<?php

use App\Livewire\Profitability\BySku;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\Profitability\SkuProfitability;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-03-20 10:00:00');
});

/**
 * Linked item of the product sold in an order of the account on the given date.
 */
function soldSkuItem(MarketplaceAccount $account, Product $product, string $soldAt, int $quantity, string $gross, ?string $margin): OrderItem
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => $soldAt, 'gross_amount' => $gross]);

    return OrderItem::factory()->for($order)->forProduct($product)->create([
        'quantity' => $quantity,
        'unit_price' => $gross,
        'gross_amount' => $gross,
        'net_amount' => $gross,
        'contribution_margin' => $margin,
    ]);
}

/**
 * @return list<string>
 */
function listedSkus(mixed $component): array
{
    return $component->instance()->rows->map(fn (SkuProfitability $row): string => $row->sku)->all();
}

test('lists the SKUs sold in the period with their margins and the marketplace breakdown', function () {
    $mercadoLivre = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();
    $shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();
    $lamp = Product::factory()->create(['sku' => 'LUMI-01', 'name' => 'Luminária']);
    $mug = Product::factory()->create(['sku' => 'CANECA-02', 'name' => 'Caneca']);
    $old = Product::factory()->create(['sku' => 'ANTIGO-03']);

    soldSkuItem($mercadoLivre, $lamp, '2026-03-02', 2, '200.00', '50.00');
    soldSkuItem($shopee, $lamp, '2026-03-05', 1, '100.00', '40.00');
    soldSkuItem($shopee, $mug, '2026-03-06', 1, '100.00', '10.00');
    soldSkuItem($shopee, $old, '2026-02-27', 1, '100.00', '10.00');

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('profitability.by-sku'))
        ->assertOk()
        ->assertSeeLivewire(BySku::class)
        ->assertSee(['LUMI-01', 'CANECA-02', 'R$ 90,00', 'R$ 30,00', '30,00%', 'Mercado Livre', 'Shopee'])
        ->assertSeeHtml('data-test="marketplace-breakdown-'.$lamp->id.'"')
        ->assertDontSee('ANTIGO-03');
});

test('sorts by MC total, highest first by default and in both directions', function () {
    $account = MarketplaceAccount::factory()->create();

    soldSkuItem($account, Product::factory()->create(['sku' => 'MEDIO']), '2026-03-02', 1, '100.00', '20.00');
    soldSkuItem($account, Product::factory()->create(['sku' => 'ALTO']), '2026-03-03', 1, '100.00', '60.00');
    soldSkuItem($account, Product::factory()->create(['sku' => 'BAIXO']), '2026-03-04', 1, '100.00', '-5.00');

    $component = Livewire::actingAs(User::factory()->financeiro()->create())->test(BySku::class);

    expect(listedSkus($component))->toBe(['ALTO', 'MEDIO', 'BAIXO']);

    $component->set('sort', ['column' => 'contribution_margin_total', 'direction' => 'asc']);

    expect(listedSkus($component))->toBe(['BAIXO', 'MEDIO', 'ALTO']);
});

test('warns about the value pending linking with a link to the unlinked SKUs', function () {
    $order = Order::factory()->create(['sold_at' => '2026-03-10']);
    OrderItem::factory()->for($order)->unlinked()->create(['quantity' => 1, 'unit_price' => '123.45', 'gross_amount' => '123.45', 'net_amount' => '100.00']);

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(BySku::class)
        ->assertSeeHtml('data-test="pending-unlinked"')
        ->assertSee('R$ 123,45')
        ->assertSeeHtml(route('unlinked-skus.index'))
        ->assertSeeHtml('data-test="empty-state"');
});

test('shows the empty state when there are no sales in the period', function () {
    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(BySku::class)
        ->assertSee('Nenhuma venda vinculada no período.')
        ->assertDontSeeHtml('data-test="pending-unlinked"');
});

test('operacional receives 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('profitability.by-sku'))
        ->assertForbidden();
});
