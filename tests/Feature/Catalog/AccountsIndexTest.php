<?php

use App\Livewire\Catalog\Accounts\Index;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\User;
use Livewire\Livewire;

test('admin sees the accounts page with marketplace, store name and status', function () {
    MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->inactive()->create(['store_name' => 'Loja Azul']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('catalog.accounts.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class)
        ->assertSee(['Marketplace', 'Nome da loja', 'Ativo'])
        ->assertSee('Loja Azul')
        ->assertSee('Shopee')
        ->assertSee('Inativo');
});

test('the three seeded marketplaces are the fixed filter options', function () {
    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Index::class);

    expect(array_column($component->instance()->marketplaceOptions, 'value'))
        ->toEqualCanonicalizing([Marketplace::MERCADO_LIVRE, Marketplace::SHOPEE, Marketplace::TIKTOK_SHOP]);
});

test('marketplace filter narrows the list and ignores unknown values', function () {
    MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Shopee']);
    MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create(['store_name' => 'Loja Meli']);

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(Index::class)
        ->set('marketplace', Marketplace::SHOPEE)
        ->assertSee('Loja Shopee')
        ->assertDontSee('Loja Meli')
        ->set('marketplace', 'inexistente')
        ->assertSet('marketplace', '')
        ->assertSee('Loja Shopee')
        ->assertSee('Loja Meli');
});

test('users without manage-accounts cannot open the page', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create())
        ->get(route('catalog.accounts.index'))
        ->assertForbidden();
})->with(['financeiro', 'operacional']);
