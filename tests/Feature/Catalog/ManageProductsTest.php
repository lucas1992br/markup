<?php

use App\Livewire\Catalog\Products\Index;
use App\Models\Listing;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCost;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $fields
 */
function submitProductForm(array $fields = []): Testable
{
    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('create')
        ->assertSet('productSlide', true);

    foreach ([
        'sku' => 'CAN-001',
        'name' => 'Caneca Azul',
        'replacement_cost' => '12,50',
        'cost_effective_from' => '2026-01-01',
        'packaging_cost' => '1.20',
        ...$fields,
    ] as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component->call('save');
}

test('creates a product and its first cost history row', function () {
    submitProductForm()
        ->assertHasNoErrors()
        ->assertSet('productSlide', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Produto criado.');

    $product = Product::query()->where('sku', 'CAN-001')->sole();

    expect($product->name)->toBe('Caneca Azul')
        ->and($product->replacement_cost)->toBe('12.50')
        ->and($product->packaging_cost)->toBe('1.20')
        ->and($product->is_active)->toBeTrue()
        ->and($product->costs()->sole()->only(['cost']))->toBe(['cost' => '12.50'])
        ->and($product->costs()->sole()->effective_from->toDateString())->toBe('2026-01-01');
});

test('the effective date defaults to today', function () {
    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('create')
        ->assertSet('form.cost_effective_from', today()->toDateString());
});

test('SKU is required and duplicate SKU fails', function () {
    Product::factory()->create(['sku' => 'CAN-001']);

    submitProductForm(['sku' => ''])->assertHasErrors(['form.sku' => 'required']);
    submitProductForm()->assertHasErrors(['form.sku' => 'unique'])->assertSet('productSlide', true);

    expect(Product::query()->where('sku', 'CAN-001')->count())->toBe(1);
});

test('negative costs and more than 2 decimal places fail', function () {
    submitProductForm(['replacement_cost' => '-1', 'packaging_cost' => '-0,10'])
        ->assertHasErrors(['form.replacement_cost' => 'min', 'form.packaging_cost' => 'min']);

    submitProductForm(['replacement_cost' => '1.234'])
        ->assertHasErrors(['form.replacement_cost' => 'decimal']);

    expect(Product::query()->count())->toBe(0);
});

test('changing the cost creates a history row and keeps the slide history', function () {
    $product = Product::factory()->create(['replacement_cost' => '10.00']);
    ProductCost::factory()->for($product)->create(['cost' => '10.00', 'effective_from' => '2026-01-01']);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $product->id)
        ->assertSet('form.replacement_cost', '10.00')
        ->assertSee(['Histórico de custo', '01/01/2026', 'R$ 10,00'])
        ->set('form.replacement_cost', '12,00')
        ->set('form.cost_effective_from', '2026-06-01')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Produto atualizado.');

    expect($product->refresh()->replacement_cost)->toBe('12.00')
        ->and($product->costs()->orderBy('effective_from')->pluck('cost')->all())->toBe(['10.00', '12.00']);
});

test('editing without changing the cost does not add history', function () {
    $product = Product::factory()->create(['replacement_cost' => '10.00', 'name' => 'Antigo']);
    ProductCost::factory()->for($product)->create(['cost' => '10.00', 'effective_from' => '2026-01-01']);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $product->id)
        ->set('form.name', 'Novo nome')
        ->set('form.is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($product->refresh()->name)->toBe('Novo nome')
        ->and($product->is_active)->toBeFalse()
        ->and($product->costs()->count())->toBe(1);
});

test('deleting a product with sales is blocked', function () {
    $product = Product::factory()->create();
    OrderItem::factory()->for($product)->create();

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('confirmDelete', $product->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'error' && str_starts_with($params['title'], 'Desative o produto'))
        ->assertNotDispatched('ts-ui:dialog')
        ->call('delete', $product->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => str_starts_with($params['title'], 'Desative o produto'));

    expect($product->fresh())->not->toBeNull();
});

test('deleting a product with listings is blocked', function () {
    $product = Product::factory()->create();
    Listing::factory()->for($product)->create();

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('delete', $product->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => str_starts_with($params['title'], 'Desative o produto'));

    expect($product->fresh())->not->toBeNull();
});

test('deleting a product without links asks for confirmation and deletes it with its history', function () {
    $product = Product::factory()->create();
    ProductCost::factory()->for($product)->create();

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('confirmDelete', $product->id)
        ->assertDispatched('ts-ui:dialog')
        ->call('delete', $product->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Produto excluído.');

    expect($product->fresh())->toBeNull()
        ->and(ProductCost::query()->count())->toBe(0);
});

test('financeiro receives 403 on the products page and actions', function () {
    $financeiro = User::factory()->financeiro()->create();
    $product = Product::factory()->create();

    $this->actingAs($financeiro)
        ->get(route('catalog.products.index'))
        ->assertForbidden();

    Livewire::actingAs($financeiro)
        ->test(Index::class)
        ->assertForbidden();

    expect($product->fresh())->not->toBeNull();
});
