<?php

use App\Livewire\Orders\Show;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

/**
 * Order with one linked item (cost snapshot, tax and MC filled), one linked item awaiting the
 * competence parameters and one unlinked item.
 */
function orderWithItems(): Order
{
    $order = Order::factory()->create(['order_code' => 'PED-9001', 'sold_at' => '2026-11-05']);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => 'CAN-AZUL', 'name' => 'Caneca Azul']))->create([
        'quantity' => 2,
        'unit_price' => '50.00',
        'gross_amount' => '100.00',
        'allocated_fees' => '12.34',
        'net_amount' => '87.66',
        'unit_cost' => '23.45',
        'packaging_cost' => '1.11',
        'tax_amount' => '6.78',
        'contribution_margin' => '31.59',
    ]);

    OrderItem::factory()->for($order)->forProduct(Product::factory()->create(['sku' => 'CAN-VERDE']))->create([
        'unit_cost' => '19.87',
        'packaging_cost' => '1.11',
        'tax_amount' => null,
        'contribution_margin' => null,
    ]);

    OrderItem::factory()->for($order)->unlinked()->create(['external_listing_code' => 'MLB777', 'external_sku' => 'SEM-PROD']);

    return $order;
}

test('detail shows the order items with products, allocations and margins', function () {
    $order = orderWithItems();

    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSeeLivewire(Show::class)
        ->assertSee('PED-9001')
        ->assertSee('CAN-AZUL')
        ->assertSee('Caneca Azul')
        ->assertSee('R$ 50,00')
        ->assertSee('R$ 12,34')
        ->assertSee('R$ 23,45')
        ->assertSee('R$ 6,78')
        ->assertSee('R$ 31,59')
        ->assertSee('CAN-VERDE');
});

test('unlinked item shows "não vinculado" with a link to the pending SKUs screen', function () {
    $order = orderWithItems();

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Show::class, ['order' => $order])
        ->assertSee('não vinculado')
        ->assertSee('MLB777')
        ->assertSeeHtml('href="'.route('unlinked-skus.index').'"');
});

test('item awaiting parameters shows the pending MC message', function () {
    $order = orderWithItems();

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Show::class, ['order' => $order])
        ->assertSee(Show::PENDING_PARAMETERS_MESSAGE)
        ->assertSee('R$ 31,59');
});

test('operacional does not receive cost or MC values in the HTML', function () {
    $order = orderWithItems();

    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('CAN-AZUL')
        ->assertSee('R$ 12,34')
        ->assertDontSee('23,45')
        ->assertDontSee('19,87')
        ->assertDontSee('6,78')
        ->assertDontSee('31,59')
        ->assertDontSee('1,11')
        ->assertDontSee(Show::PENDING_PARAMETERS_MESSAGE)
        ->assertDontSee('MC do pedido');
});

test('orders list links to the order detail', function () {
    $this->travelTo('2026-11-15');
    $order = orderWithItems();

    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('orders.index'))
        ->assertSeeHtml('href="'.route('orders.show', $order).'"');
});

test('guests cannot open the order detail', function () {
    $this->get(route('orders.show', Order::factory()->create()))->assertRedirect(route('login'));
});
