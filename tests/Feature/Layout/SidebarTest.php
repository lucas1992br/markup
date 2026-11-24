<?php

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/**
 * Register a stub page for every menu route, as the later phases will do for the real pages.
 */
function registerMenuRoutes(): void
{
    foreach (Navigation::MENU as $group) {
        foreach ($group['items'] as $item) {
            Route::middleware('web')
                ->get('/stub/'.$item['route'], fn (): string => Blade::render('<x-layouts.app>Página</x-layouts.app>'))
                ->name($item['route']);
        }
    }

    Route::getRoutes()->refreshNameLookups();
}

test('operacional does not see items outside its permissions', function () {
    registerMenuRoutes();

    $this->actingAs(User::factory()->operacional()->create())
        ->blade('<x-layouts.app>Conteúdo</x-layouts.app>')
        ->assertSee(['Pedidos', 'SKUs não vinculados', 'Produtos', 'Anúncios'])
        ->assertDontSee(['Despesas fixas', 'Usuários', 'Dashboard', 'Importações', 'Precificação']);
});

test('admin sees every item with a registered route', function () {
    registerMenuRoutes();

    $view = $this->actingAs(User::factory()->admin()->create())
        ->blade('<x-layouts.app>Conteúdo</x-layouts.app>');

    foreach (Navigation::MENU as $group) {
        if ($group['label'] !== null) {
            $view->assertSee($group['label']);
        }

        foreach ($group['items'] as $item) {
            $view->assertSee('data-menu-item="'.$item['route'].'"', false);
        }
    }
});

test('items whose route is not registered are hidden', function () {
    $view = $this->actingAs(User::factory()->admin()->create())
        ->blade('<x-layouts.app>Conteúdo</x-layouts.app>')
        ->assertSee('Conteúdo');

    foreach (Navigation::MENU as $group) {
        foreach ($group['items'] as $item) {
            Route::has($item['route'])
                ? $view->assertSee('data-menu-item="'.$item['route'].'"', false)
                : $view->assertDontSee('data-menu-item="'.$item['route'].'"', false);
        }
    }
});

test('the item of the current page is highlighted', function () {
    registerMenuRoutes();

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get('/stub/imports.index')
        ->assertOk();

    expect($response->getContent())
        ->toMatch('/<a[^>]*aria-current="page"[^>]*data-menu-item="imports.index"/')
        ->not->toMatch('/<a[^>]*aria-current="page"[^>]*data-menu-item="orders.index"/');
});

test('header shows the user name, logout and the toast and dialog containers', function () {
    $this->actingAs(User::factory()->financeiro()->create(['name' => 'Joana Prado']))
        ->blade('<x-layouts.app>Conteúdo</x-layouts.app>')
        ->assertSee('Joana Prado')
        ->assertSee('action="'.route('logout').'"', false)
        ->assertSee('Sair')
        ->assertSee('ts-ui:toast', false)
        ->assertSee('ts-ui:dialog', false);
});
