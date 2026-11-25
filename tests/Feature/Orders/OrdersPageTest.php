<?php

use App\Livewire\Orders\Index;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\User;
use App\Support\Filters\AccountFilter;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-11-15 10:00:00');
});

/**
 * Codes of the orders listed on the current page of the component.
 *
 * @return list<string>
 */
function listedOrderCodes(mixed $component): array
{
    return $component->instance()->rows->getCollection()->pluck('order_code')->all();
}

test('lists the orders of the current month by default, most recent first', function () {
    Order::factory()->create(['order_code' => 'NOV-01', 'sold_at' => '2026-11-03']);
    Order::factory()->create(['order_code' => 'NOV-20', 'sold_at' => '2026-11-20']);
    Order::factory()->create(['order_code' => 'OUT-31', 'sold_at' => '2026-10-31']);

    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee('NOV-20')
        ->assertSee('NOV-01')
        ->assertDontSee('OUT-31');

    $component = Livewire::actingAs(User::factory()->operacional()->create())->test(Index::class);

    expect(listedOrderCodes($component))->toBe(['NOV-20', 'NOV-01']);
});

test('status filter returns only orders in that status', function () {
    Order::factory()->create(['order_code' => 'PAGO-1', 'sold_at' => '2026-11-05']);
    Order::factory()->canceled()->create(['order_code' => 'CANC-1', 'sold_at' => '2026-11-06']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('status', OrderStatus::fromSlug(OrderStatus::CANCELED)->id);

    expect(listedOrderCodes($component))->toBe(['CANC-1']);
});

test('period filter excludes orders sold outside it', function () {
    Order::factory()->create(['order_code' => 'SET-10', 'sold_at' => '2026-09-10']);
    Order::factory()->create(['order_code' => 'SET-30', 'sold_at' => '2026-09-30']);
    Order::factory()->create(['order_code' => 'OUT-01', 'sold_at' => '2026-10-01']);
    Order::factory()->create(['order_code' => 'AGO-31', 'sold_at' => '2026-08-31']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('period', ['2026-09-01', '2026-09-30']);

    expect(listedOrderCodes($component))->toBe(['SET-30', 'SET-10']);
});

test('search by code finds the order', function () {
    Order::factory()->create(['order_code' => '2000001234', 'sold_at' => '2026-11-05']);
    Order::factory()->create(['order_code' => '2000009999', 'sold_at' => '2026-11-06']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('search', '1234');

    expect(listedOrderCodes($component))->toBe(['2000001234']);
});

test('filters combine account, status, period and search', function () {
    $shopee = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();
    $other = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();

    Order::factory()->forAccount($shopee)->create(['order_code' => 'ABC-1', 'sold_at' => '2026-11-05']);
    Order::factory()->forAccount($other)->create(['order_code' => 'ABC-2', 'sold_at' => '2026-11-05']);
    Order::factory()->forAccount($shopee)->canceled()->create(['order_code' => 'ABC-3', 'sold_at' => '2026-11-05']);
    Order::factory()->forAccount($shopee)->create(['order_code' => 'XYZ-4', 'sold_at' => '2026-11-05']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('account', AccountFilter::ACCOUNT_PREFIX.$shopee->id)
        ->set('status', OrderStatus::fromSlug(OrderStatus::PAID)->id)
        ->set('search', 'ABC');

    expect(listedOrderCodes($component))->toBe(['ABC-1']);
});

test('sorts by an allowed column and paginates', function () {
    Order::factory()->count(3)->sequence(
        ['order_code' => 'A', 'gross_amount' => '300.00', 'sold_at' => '2026-11-01'],
        ['order_code' => 'B', 'gross_amount' => '100.00', 'sold_at' => '2026-11-02'],
        ['order_code' => 'C', 'gross_amount' => '200.00', 'sold_at' => '2026-11-03'],
    )->create();

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('sortBy', 'gross_amount');

    expect(listedOrderCodes($component))->toBe(['B', 'C', 'A']);

    Order::factory()->count(20)->create(['sold_at' => '2026-11-10']);
    $component->call('$refresh');

    $rows = $component->instance()->rows;
    expect($rows->perPage())->toBe(15)->and($rows->total())->toBe(23);
});

test('loads account, marketplace and status without N+1 queries', function () {
    Order::factory()->count(5)->create(['sold_at' => '2026-11-05']);

    $component = Livewire::actingAs(User::factory()->financeiro()->create())->test(Index::class);

    DB::enableQueryLog();
    unset($component->instance()->rows);
    $component->instance()->rows->each(fn (Order $order) => [
        $order->marketplaceAccount->marketplace->name,
        $order->orderStatus->name,
    ]);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBeLessThanOrEqual(5);
});

test('operacional does not see the MC column', function () {
    $order = Order::factory()->create(['order_code' => 'MC-1', 'sold_at' => '2026-11-05']);
    OrderItem::factory()->for($order)->create(['contribution_margin' => '87.65']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())->test(Index::class);

    expect(collect($component->instance()->headers)->pluck('index'))->not->toContain('contribution_margin_total');
    $component->assertSee('MC-1')
        ->assertDontSee('87,65')
        ->assertDontSeeHtml('data-test="order-margin"');

    $component->call('sortBy', 'contribution_margin_total')
        ->assertSet('sort', ['column' => 'sold_at', 'direction' => 'desc']);
});

test('financeiro sees the MC column with the order margin', function () {
    $order = Order::factory()->create(['order_code' => 'MC-1', 'sold_at' => '2026-11-05']);
    OrderItem::factory()->for($order)->create(['contribution_margin' => '80.00']);
    OrderItem::factory()->for($order)->create(['contribution_margin' => '7.65']);

    $component = Livewire::actingAs(User::factory()->financeiro()->create())->test(Index::class);

    expect(collect($component->instance()->headers)->pluck('index'))->toContain('contribution_margin_total');
    $component->assertSeeHtml('data-test="order-margin"')
        ->assertSee('R$ 87,65');
});

test('the page is read-only', function () {
    Order::factory()->create(['sold_at' => '2026-11-05']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->assertDontSeeHtml('wire:click="delete')
        ->assertDontSeeHtml('wire:click="edit');
});

test('guests are sent to the login page', function () {
    $this->get(route('orders.index'))->assertRedirect(route('login'));
});
