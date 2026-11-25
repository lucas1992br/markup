<?php

use App\Livewire\UnlinkedSkus\Index;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

/**
 * Unlinked item of the account sold on 15/03/2026 through MLB500 / CAN-AZUL.
 *
 * @param  array<string, mixed>  $attributes
 */
function unlinkedSale(MarketplaceAccount $account, string $grossAmount, array $attributes = []): OrderItem
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-15']);

    return OrderItem::factory()->for($order)->unlinked()->create([
        'external_listing_code' => 'MLB500',
        'external_sku' => 'CAN-AZUL',
        'external_variation' => '',
        'quantity' => 1,
        'unit_price' => $grossAmount,
        'gross_amount' => $grossAmount,
        'net_amount' => $grossAmount,
        ...$attributes,
    ]);
}

/**
 * Group key of the MLB500 / CAN-AZUL group of the account, as rendered in the table actions.
 */
function saleGroupKey(MarketplaceAccount $account): string
{
    return base64_encode((string) json_encode([$account->id, 'MLB500', 'CAN-AZUL', '']));
}

beforeEach(function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'tax_rate' => '0.0600']);
});

test('the group is listed with its item count and pending gross total', function () {
    $account = MarketplaceAccount::factory()->create(['store_name' => 'Loja Azul']);
    unlinkedSale($account, '100.00');
    unlinkedSale($account, '50.50');
    unlinkedSale(MarketplaceAccount::factory()->create(), '999.00');

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->set('account', $account->id)
        ->assertSee(['Loja Azul', 'MLB500', 'CAN-AZUL', 'R$ 150,50'])
        ->assertSeeHtml('data-test="items-count">2<')
        ->assertDontSee('R$ 999,00');
});

test('linking to an existing product creates the listing and clears the group', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create(['replacement_cost' => '30.00', 'packaging_cost' => '2.00']);
    $items = collect([unlinkedSale($account, '100.00'), unlinkedSale($account, '100.00')]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('openLink', saleGroupKey($account))
        ->assertSet('linkModal', true)
        ->set('productId', $product->id)
        ->call('link')
        ->assertHasNoErrors()
        ->assertSet('linkModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === '2 itens vinculados.')
        ->assertDontSee('MLB500');

    $listing = Listing::query()->sole();

    expect($listing)
        ->product_id->toBe($product->id)
        ->marketplace_account_id->toBe($account->id)
        ->listing_code->toBe('MLB500')
        ->marketplace_sku->toBe('CAN-AZUL')
        ->and(OrderItem::query()->unlinked()->count())->toBe(0);

    foreach ($items as $item) {
        expect($item->fresh())
            ->listing_id->toBe($listing->id)
            ->contribution_margin->not->toBeNull();
    }
});

test('operacional and financeiro can link', function (string $role) {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create();
    unlinkedSale($account, '100.00');

    $this->actingAs(User::factory()->{$role}()->create())
        ->get(route('unlinked-skus.index'))
        ->assertOk();

    Livewire::actingAs(User::factory()->{$role}()->create())
        ->test(Index::class)
        ->call('openLink', saleGroupKey($account))
        ->set('productId', $product->id)
        ->call('link')
        ->assertHasNoErrors();

    expect(OrderItem::query()->unlinked()->count())->toBe(0);
})->with(['operacional', 'financeiro']);

test('linking requires a product', function () {
    $account = MarketplaceAccount::factory()->create();
    unlinkedSale($account, '100.00');

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('openLink', saleGroupKey($account))
        ->call('link')
        ->assertHasErrors(['productId' => 'required']);

    expect(Listing::query()->count())->toBe(0);
});

test('financeiro cannot create a product from the screen', function () {
    $account = MarketplaceAccount::factory()->create();
    unlinkedSale($account, '100.00');

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->assertSee('Vincular')
        ->assertDontSee('Criar produto e vincular')
        ->call('openCreateProduct', saleGroupKey($account))
        ->assertForbidden();

    expect(Product::query()->count())->toBe(0);
});

test('admin creates a product and links the group', function () {
    $account = MarketplaceAccount::factory()->create();
    $item = unlinkedSale($account, '100.00');

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->assertSee('Criar produto e vincular')
        ->call('openCreateProduct', saleGroupKey($account))
        ->assertSet('productModal', true)
        ->assertSet('productForm.sku', 'CAN-AZUL')
        ->assertSet('productForm.cost_effective_from', '2026-03-15')
        ->set('productForm.name', 'Caneca azul')
        ->set('productForm.replacement_cost', '30,00')
        ->set('productForm.packaging_cost', '2,00')
        ->call('createProductAndLink')
        ->assertHasNoErrors()
        ->assertSet('productModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === '1 item vinculado.');

    $product = Product::query()->where('sku', 'CAN-AZUL')->sole();

    expect($item->fresh())
        ->product_id->toBe($product->id)
        ->unit_cost->toBe('30.00')
        ->contribution_margin->not->toBeNull();
});

test('the menu shows the number of pending groups', function () {
    $account = MarketplaceAccount::factory()->create();
    unlinkedSale($account, '100.00');
    unlinkedSale($account, '100.00');
    unlinkedSale($account, '100.00', ['external_listing_code' => 'MLB777']);

    $html = (string) $this->actingAs(User::factory()->operacional()->create())
        ->blade('<x-layouts.app>Conteúdo</x-layouts.app>');

    expect($html)->toMatch('#data-menu-item="unlinked-skus.index"(?:(?!</a>)[\s\S])*<span[^>]*>\s*2\s*</span>#');

    OrderItem::query()->update(['product_id' => Product::factory()->create()->id]);

    expect((string) $this->blade('<x-layouts.app>Conteúdo</x-layouts.app>'))
        ->not->toMatch('#data-menu-item="unlinked-skus.index"(?:(?!</a>)[\s\S])*<span[^>]*>\s*\d+\s*</span>#');
});

test('users without link-skus cannot open the page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('unlinked-skus.index'))->assertForbidden();
});
