<?php

use App\Http\Controllers\HomeController;
use App\Livewire\Catalog;
use App\Livewire\Dashboard;
use App\Livewire\Imports;
use App\Livewire\Orders;
use App\Livewire\Pricing;
use App\Livewire\Profitability;
use App\Livewire\UnlinkedSkus;
use App\Livewire\Users;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Application pages
|--------------------------------------------------------------------------
|
| Every page is a full-page Livewire component behind `auth` + `active`, protected by
| `can:<permission>` and named by area. Each phase registers its routes here as it builds
| the page; the sidebar (App\Support\Navigation) only shows items whose route exists:
|
|   dashboard                                   can:view-dashboard
|   imports.*                                   can:manage-imports
|   orders.*                                    can:view-orders
|   unlinked-skus.*                             can:link-skus
|   profitability.by-sku                        can:view-margins
|   profitability.{abc,matrix,evolution}        can:view-analytics
|   pricing.expenses.*                          can:manage-expenses
|   pricing.parameters.*                        can:manage-pricing-parameters
|   pricing.{simulator,deviation}               can:use-pricing
|   catalog.{products,listings,accounts,fees}.* can:manage-{products,listings,accounts,fees}
|   users.*                                     can:manage-users
|
| Example: Route::livewire('/produtos', Catalog\Products\Index::class)
|              ->middleware('can:manage-products')->name('catalog.products.index');
|
*/

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/', HomeController::class)->name('home');

    Route::livewire('/dashboard', Dashboard::class)
        ->middleware('can:view-dashboard')
        ->name('dashboard');

    Route::livewire('/importacoes', Imports\Index::class)
        ->middleware('can:manage-imports')
        ->name('imports.index');

    Route::livewire('/importacoes/{import}', Imports\Show::class)
        ->middleware('can:manage-imports')
        ->name('imports.show');

    Route::livewire('/pedidos', Orders\Index::class)
        ->middleware('can:view-orders')
        ->name('orders.index');

    Route::livewire('/pedidos/{order}', Orders\Show::class)
        ->middleware('can:view-orders')
        ->name('orders.show');

    Route::livewire('/skus-nao-vinculados', UnlinkedSkus\Index::class)
        ->middleware('can:link-skus')
        ->name('unlinked-skus.index');

    Route::livewire('/rentabilidade', Profitability\BySku::class)
        ->middleware('can:view-margins')
        ->name('profitability.by-sku');

    Route::livewire('/curva-abc', Profitability\AbcCurve::class)
        ->middleware('can:view-analytics')
        ->name('profitability.abc');

    Route::livewire('/matriz-volume-margem', Profitability\Matrix::class)
        ->middleware('can:view-analytics')
        ->name('profitability.matrix');

    Route::livewire('/evolucao-de-margem', Profitability\Evolution::class)
        ->middleware('can:view-analytics')
        ->name('profitability.evolution');

    Route::livewire('/despesas-fixas', Pricing\Expenses\Index::class)
        ->middleware('can:manage-expenses')
        ->name('pricing.expenses.index');

    Route::livewire('/parametros', Pricing\Parameters\Index::class)
        ->middleware('can:manage-pricing-parameters')
        ->name('pricing.parameters.index');

    Route::livewire('/simulador', Pricing\Simulator::class)
        ->middleware('can:use-pricing')
        ->name('pricing.simulator');

    Route::livewire('/desvio-de-margem', Pricing\MarginDeviation::class)
        ->middleware('can:use-pricing')
        ->name('pricing.deviation');

    Route::livewire('/contas', Catalog\Accounts\Index::class)
        ->middleware('can:manage-accounts')
        ->name('catalog.accounts.index');

    Route::livewire('/produtos', Catalog\Products\Index::class)
        ->middleware('can:manage-products')
        ->name('catalog.products.index');

    Route::livewire('/anuncios', Catalog\Listings\Index::class)
        ->middleware('can:manage-listings')
        ->name('catalog.listings.index');

    Route::livewire('/taxas', Catalog\Fees\Index::class)
        ->middleware('can:manage-fees')
        ->name('catalog.fees.index');

    Route::livewire('/usuarios', Users\Index::class)
        ->middleware('can:manage-users')
        ->name('users.index');
});
