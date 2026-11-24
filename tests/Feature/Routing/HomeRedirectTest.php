<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Register stub pages for the profile home screens (built by later phases).
 */
function registerHomeScreens(): void
{
    Route::middleware('web')->get('/stub/dashboard', fn (): string => 'Dashboard')->name('dashboard');
    Route::middleware('web')->get('/stub/pedidos', fn (): string => 'Pedidos')->name('orders.index');

    Route::getRoutes()->refreshNameLookups();
}

test('guest visiting / is redirected to login', function () {
    $this->get('/')->assertRedirect(route('login'));
});

test('authenticated user is sent to the home screen of their profile', function (string $role, string $expectedRoute) {
    registerHomeScreens();

    $this->actingAs(User::factory()->{$role}()->create())
        ->get('/')
        ->assertRedirect(route($expectedRoute));
})->with([
    'admin' => ['admin', 'dashboard'],
    'financeiro' => ['financeiro', 'dashboard'],
    'operacional' => ['operacional', 'orders.index'],
]);

test('user deactivated during the session is logged out on the next request', function () {
    registerHomeScreens();

    $this->actingAs(User::factory()->financeiro()->inactive()->create())
        ->get('/')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
