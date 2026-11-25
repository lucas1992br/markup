<?php

use App\Livewire\Catalog\Products\Index;
use App\Models\Product;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Open the create slide filled as a kit with the given component rows.
 *
 * @param  list<array{product_id: int|null, quantity: int|string}>  $components
 */
function kitForm(array $components): Testable
{
    return Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('create')
        ->set('form.sku', 'KIT-001')
        ->set('form.name', 'Kit Presente')
        ->set('form.packaging_cost', '2,00')
        ->set('form.is_kit', true)
        ->set('form.components', $components);
}

beforeEach(function () {
    $this->componentA = Product::factory()->create(['sku' => 'A-001', 'replacement_cost' => '10.00']);
    $this->componentB = Product::factory()->create(['sku' => 'B-001', 'replacement_cost' => '5.00']);
});

test('saves a kit with 2 components and no cost history of its own', function () {
    kitForm([
        ['product_id' => $this->componentA->id, 'quantity' => 2],
        ['product_id' => $this->componentB->id, 'quantity' => '1'],
    ])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('productSlide', false);

    $kit = Product::query()->where('sku', 'KIT-001')->sole();

    expect($kit->is_kit)->toBeTrue()
        ->and($kit->packaging_cost)->toBe('2.00')
        ->and($kit->costs()->count())->toBe(0)
        ->and($kit->components->pluck('pivot.quantity', 'id')->all())
        ->toEqual([$this->componentA->id => 2, $this->componentB->id => 1]);
});

test('checking kit starts with an empty component row', function () {
    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('create')
        ->set('form.is_kit', true)
        ->assertSet('form.components', [['product_id' => null, 'quantity' => 1]]);
});

test('kit containing itself fails', function () {
    $kit = Product::factory()->create(['sku' => 'KIT-SELF', 'is_kit' => true]);
    $kit->components()->attach($this->componentA->id, ['quantity' => 1]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $kit->id)
        ->set('form.components', [
            ['product_id' => $this->componentA->id, 'quantity' => 1],
            ['product_id' => $kit->id, 'quantity' => 1],
        ])
        ->call('save')
        ->assertHasErrors(['form.components.1.product_id' => 'not_in'])
        ->assertSee('O kit não pode conter a si mesmo.');

    expect($kit->components()->count())->toBe(1);
});

test('kit containing another kit fails', function () {
    $otherKit = Product::factory()->kit(2)->create();

    kitForm([['product_id' => $otherKit->id, 'quantity' => 1]])
        ->call('save')
        ->assertHasErrors(['form.components.0.product_id' => 'exists'])
        ->assertSee('Um kit não pode conter outro kit.');

    expect(Product::query()->where('sku', 'KIT-001')->exists())->toBeFalse();
});

test('quantity 0 or fractional fails', function (int|string $quantity) {
    kitForm([['product_id' => $this->componentA->id, 'quantity' => $quantity]])
        ->call('save')
        ->assertHasErrors('form.components.0.quantity');

    expect(Product::query()->where('sku', 'KIT-001')->exists())->toBeFalse();
})->with([0, '1.5']);

test('kit without components fails', function () {
    kitForm([])
        ->call('save')
        ->assertHasErrors(['form.components' => 'required'])
        ->assertSee('Adicione ao menos um componente ao kit.');

    expect(Product::query()->where('sku', 'KIT-001')->exists())->toBeFalse();
});

test('repeated component is rejected', function () {
    kitForm([
        ['product_id' => $this->componentA->id, 'quantity' => 1],
        ['product_id' => $this->componentA->id, 'quantity' => 2],
    ])
        ->call('save')
        ->assertHasErrors(['form.components.0.product_id' => 'distinct'])
        ->assertSee('Componente repetido no kit.');

    expect(Product::query()->where('sku', 'KIT-001')->exists())->toBeFalse();
});

test('displayed kit cost is the weighted sum of the components', function () {
    $component = kitForm([
        ['product_id' => $this->componentA->id, 'quantity' => 2],
        ['product_id' => $this->componentB->id, 'quantity' => 1],
    ]);

    expect($component->instance()->kitCost)->toBe('25.00');

    $component->assertSeeHtml('data-test="kit-cost"')
        ->assertSee('R$ 25,00')
        ->set('form.components.1.quantity', 3)
        ->assertSee('R$ 35,00');
});

test('a component of a kit cannot become a kit', function () {
    $kit = Product::factory()->create(['is_kit' => true]);
    $kit->components()->attach($this->componentA->id, ['quantity' => 1]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $this->componentA->id)
        ->set('form.is_kit', true)
        ->set('form.components', [['product_id' => $this->componentB->id, 'quantity' => 1]])
        ->call('save')
        ->assertHasErrors('form.is_kit');

    expect($this->componentA->refresh()->is_kit)->toBeFalse();
});

test('unchecking kit asks for confirmation before removing the components', function () {
    $kit = Product::factory()->create(['is_kit' => true, 'replacement_cost' => '0.00']);
    $kit->components()->attach([$this->componentA->id => ['quantity' => 2]]);

    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $kit->id)
        ->set('form.is_kit', false)
        ->assertDispatched('ts-ui:dialog')
        ->assertSet('form.is_kit', true)
        ->assertCount('form.components', 1);

    expect($kit->components()->count())->toBe(1);

    $component->call('removeKitComponents')
        ->assertSet('form.is_kit', false)
        ->assertSet('form.components', [])
        ->set('form.replacement_cost', '30,00')
        ->call('save')
        ->assertHasNoErrors();

    expect($kit->refresh()->is_kit)->toBeFalse()
        ->and($kit->components()->count())->toBe(0)
        ->and($kit->replacement_cost)->toBe('30.00');
});

test('editing a kit loads its components', function () {
    $kit = Product::factory()->create(['is_kit' => true]);
    $kit->components()->attach([$this->componentA->id => ['quantity' => 2], $this->componentB->id => ['quantity' => 1]]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('edit', $kit->id)
        ->assertSet('form.is_kit', true)
        ->assertSet('form.components', [
            ['product_id' => $this->componentA->id, 'quantity' => 2],
            ['product_id' => $this->componentB->id, 'quantity' => 1],
        ])
        ->assertSee('R$ 25,00');
});
