<?php

use App\Livewire\Catalog\Listings\Index;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $fields
 */
function submitListingForm(MarketplaceAccount $account, Product $product, array $fields = []): Testable
{
    $component = Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('create')
        ->assertSet('listingModal', true);

    foreach ([
        'product_id' => $product->id,
        'marketplace_account_id' => $account->id,
        'listing_code' => 'MLB123456',
        'marketplace_sku' => 'CAN-AZUL',
        'variation' => '',
        'current_price' => '129,90',
        ...$fields,
    ] as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component->call('save');
}

test('operacional creates a listing', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create();

    submitListingForm($account, $product)
        ->assertHasNoErrors()
        ->assertSet('listingModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Anúncio criado.');

    expect(Listing::query()->sole())
        ->product_id->toBe($product->id)
        ->marketplace_account_id->toBe($account->id)
        ->listing_code->toBe('MLB123456')
        ->marketplace_sku->toBe('CAN-AZUL')
        ->variation->toBe('')
        ->current_price->toBe('129.90');
});

test('creating a listing through the screen links the imported pending items', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create();
    $item = OrderItem::factory()
        ->for(Order::factory()->forAccount($account))
        ->unlinked()
        ->create(['external_listing_code' => 'MLB123456']);

    submitListingForm($account, $product)
        ->assertHasNoErrors()
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['description'] === '1 item pendente vinculado.');

    expect($item->fresh()->product_id)->toBe($product->id);
});

test('duplicated account, code and variation fails with a friendly message', function () {
    $account = MarketplaceAccount::factory()->create();
    Listing::factory()->for($account)->create(['listing_code' => 'MLB123456', 'variation' => '']);

    submitListingForm($account, Product::factory()->create())
        ->assertHasErrors(['form.listing_code' => 'unique'])
        ->assertSee('Já existe um anúncio desta conta com este código e variação.');

    expect(Listing::query()->count())->toBe(1);
});

test('the same code with another variation passes', function () {
    $account = MarketplaceAccount::factory()->create();
    Listing::factory()->for($account)->create(['listing_code' => 'MLB123456', 'variation' => 'Azul']);

    submitListingForm($account, Product::factory()->create(), ['variation' => 'Vermelho'])->assertHasNoErrors();

    expect(Listing::query()->where('listing_code', 'MLB123456')->count())->toBe(2);
});

test('a negative current price is rejected and an empty one is accepted', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create();

    submitListingForm($account, $product, ['current_price' => '-1'])->assertHasErrors(['form.current_price' => 'min']);
    submitListingForm($account, $product, ['current_price' => ''])->assertHasNoErrors();

    expect(Listing::query()->sole()->current_price)->toBeNull();
});

test('deleting a listing with linked items is blocked', function () {
    $listing = Listing::factory()->create();
    OrderItem::factory()->forProduct($listing->product)->create(['listing_id' => $listing->id]);

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('delete', $listing->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'error' && $params['title'] === Index::HAS_ITEMS_MESSAGE);

    expect($listing->fresh())->not->toBeNull();
});

test('a listing without items is deleted', function () {
    $listing = Listing::factory()->create();

    Livewire::actingAs(User::factory()->operacional()->create())
        ->test(Index::class)
        ->call('delete', $listing->id)
        ->assertHasNoErrors();

    expect($listing->fresh())->toBeNull();
});

test('the list filters by account and product and searches by code or platform SKU', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create();
    Listing::factory()->for($account)->for($product)->create(['listing_code' => 'MLB-ALVO', 'marketplace_sku' => 'SKU-ALVO']);
    Listing::factory()->create(['listing_code' => 'MLB-OUTRO', 'marketplace_sku' => 'SKU-OUTRO']);

    $component = Livewire::actingAs(User::factory()->operacional()->create())->test(Index::class);

    $component->set('account', $account->id)->assertSee('MLB-ALVO')->assertDontSee('MLB-OUTRO');
    $component->set('account', null)->set('product', $product->id)->assertSee('MLB-ALVO')->assertDontSee('MLB-OUTRO');
    $component->set('product', null)->set('search', 'SKU-OUTRO')->assertSee('MLB-OUTRO')->assertDontSee('MLB-ALVO');
});

test('financeiro receives 403', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('catalog.listings.index'))
        ->assertForbidden();

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->assertForbidden();
});

test('operacional opens the page', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('catalog.listings.index'))
        ->assertOk()
        ->assertSee('Anúncios');
});
