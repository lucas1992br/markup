<?php

use App\Livewire\Catalog\Accounts\Index;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\Order;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function createAccountThroughForm(string $marketplaceSlug, string $storeName): Testable
{
    return Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('create')
        ->assertSet('accountModal', true)
        ->set('form.marketplace_id', Marketplace::fromSlug($marketplaceSlug)->id)
        ->set('form.store_name', $storeName)
        ->call('save');
}

test('admin creates two accounts on the same marketplace', function () {
    createAccountThroughForm(Marketplace::SHOPEE, 'Loja Um')
        ->assertHasNoErrors()
        ->assertSet('accountModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Conta criada.');

    createAccountThroughForm(Marketplace::SHOPEE, 'Loja Dois')->assertHasNoErrors();

    expect(MarketplaceAccount::query()->where('marketplace_id', Marketplace::fromSlug(Marketplace::SHOPEE)->id)->pluck('store_name')->all())
        ->toEqualCanonicalizing(['Loja Um', 'Loja Dois']);
});

test('marketplace and store name are required', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('create')
        ->call('save')
        ->assertHasErrors(['form.marketplace_id' => 'required', 'form.store_name' => 'required'])
        ->assertSet('accountModal', true);
});

test('duplicate store name on the same marketplace fails', function () {
    MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Repetida']);

    createAccountThroughForm(Marketplace::SHOPEE, 'Loja Repetida')
        ->assertHasErrors(['form.store_name' => 'unique'])
        ->assertSet('accountModal', true);

    expect(MarketplaceAccount::query()->where('store_name', 'Loja Repetida')->count())->toBe(1);
});

test('same store name on another marketplace passes', function () {
    MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Compartilhada']);

    createAccountThroughForm(Marketplace::MERCADO_LIVRE, 'Loja Compartilhada')->assertHasNoErrors();

    expect(MarketplaceAccount::query()->where('store_name', 'Loja Compartilhada')->count())->toBe(2);
});

test('admin edits an account keeping its own name', function () {
    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Antiga']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('edit', $account->id)
        ->assertSet('form.store_name', 'Loja Antiga')
        ->set('form.is_active', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Conta atualizada.');

    expect($account->refresh()->is_active)->toBeFalse()
        ->and($account->store_name)->toBe('Loja Antiga');
});

test('deleting an account with orders is blocked', function () {
    $account = MarketplaceAccount::factory()->create();
    Order::factory()->for($account, 'marketplaceAccount')->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('confirmDelete', $account->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'error' && $params['title'] === 'Desative a conta em vez de excluir')
        ->assertNotDispatched('ts-ui:dialog')
        ->call('delete', $account->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Desative a conta em vez de excluir');

    expect($account->fresh())->not->toBeNull();
});

test('deleting an account with fees is blocked', function () {
    $account = MarketplaceAccount::factory()->create();
    MarketplaceFee::factory()->for($account)->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('delete', $account->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Desative a conta em vez de excluir');

    expect($account->fresh())->not->toBeNull();
});

test('deleting an account without links asks for confirmation and deletes it', function () {
    $account = MarketplaceAccount::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->call('confirmDelete', $account->id)
        ->assertDispatched('ts-ui:dialog')
        ->call('delete', $account->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Conta excluída.');

    expect($account->fresh())->toBeNull();
});

test('financeiro receives 403 on the accounts page and actions', function () {
    $financeiro = User::factory()->financeiro()->create();
    $account = MarketplaceAccount::factory()->create();

    $this->actingAs($financeiro)
        ->get(route('catalog.accounts.index'))
        ->assertForbidden();

    Livewire::actingAs($financeiro)
        ->test(Index::class)
        ->assertForbidden();

    expect($account->fresh())->not->toBeNull();
});
