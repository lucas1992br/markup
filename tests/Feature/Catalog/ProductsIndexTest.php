<?php

use App\Livewire\Catalog\Products\Index;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('operacional sees the products page with costs, packaging, kit and status', function () {
    Product::factory()->inactive()->create(['sku' => 'CAN-001', 'name' => 'Caneca Azul', 'replacement_cost' => '12.34', 'packaging_cost' => '1.50']);

    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('catalog.products.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee(['SKU', 'Nome', 'Custo atual', 'Embalagem', 'Kit', 'Ativo'])
        ->assertSee(['CAN-001', 'Caneca Azul', 'R$ 12,34', 'R$ 1,50', 'Inativo']);
});

test('kits show the cost computed from their components', function () {
    $componentA = Product::factory()->create(['replacement_cost' => '10.00']);
    $componentB = Product::factory()->create(['replacement_cost' => '5.00']);
    $kit = Product::factory()->create(['is_kit' => true, 'replacement_cost' => '0.00', 'name' => 'Kit Presente']);
    $kit->components()->attach([$componentA->id => ['quantity' => 2], $componentB->id => ['quantity' => 1]]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('search', 'Kit Presente')
        ->assertSee('R$ 25,00')
        ->assertSeeHtml("current-cost-{$kit->id}");
});

test('search by SKU or name and the status filter narrow the list', function () {
    Product::factory()->create(['sku' => 'ABC-111', 'name' => 'Copo Térmico']);
    Product::factory()->inactive()->create(['sku' => 'XYZ-222', 'name' => 'Garrafa']);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('search', 'abc-1')
        ->assertSee('Copo Térmico')
        ->assertDontSee('Garrafa')
        ->set('search', 'garraf')
        ->assertSee('XYZ-222')
        ->assertDontSee('ABC-111')
        ->set('search', '')
        ->set('status', 'active')
        ->assertSee('ABC-111')
        ->assertDontSee('XYZ-222')
        ->set('status', 'inactive')
        ->assertSee('XYZ-222')
        ->assertDontSee('ABC-111')
        ->set('status', 'qualquer')
        ->assertSet('status', '');
});

test('sorting by SKU orders the list', function () {
    Product::factory()->create(['sku' => 'BBB-1']);
    Product::factory()->create(['sku' => 'AAA-1']);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->assertSeeInOrder(['AAA-1', 'BBB-1'])
        ->call('sortBy', 'sku')
        ->assertSeeInOrder(['BBB-1', 'AAA-1']);
});

test('listing kits does not run one query per row', function () {
    $user = User::factory()->operacional()->create();

    $countQueries = function () use ($user): int {
        Livewire::actingAs($user)->test(Index::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        Livewire::actingAs($user)->test(Index::class);

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    Product::factory()->kit(2)->create();
    $withOneKit = $countQueries();

    Product::factory()->count(4)->kit(2)->create();
    $withFiveKits = $countQueries();

    expect($withFiveKits)->toBe($withOneKit);
});

test('financeiro cannot open the products page', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('catalog.products.index'))
        ->assertForbidden();
});
