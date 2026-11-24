<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Register stub pages for the profile home screens (the real pages come in phases 12/15).
 */
function registerProfileHomeScreens(): void
{
    Route::middleware(['web', 'auth', 'active'])->get('/stub/dashboard', fn (): string => 'Dashboard')->name('dashboard');
    Route::middleware(['web', 'auth', 'active'])->get('/stub/pedidos', fn (): string => 'Pedidos')->name('orders.index');

    Route::getRoutes()->refreshNameLookups();
}

test('user is redirected to the home screen of their profile after login', function (string $role, string $expectedRoute) {
    registerProfileHomeScreens();

    $user = User::factory()->{$role}()->create(['email' => "{$role}@example.com"]);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route($expectedRoute));

    $this->assertAuthenticatedAs($user);
})->with([
    'admin' => ['admin', 'dashboard'],
    'financeiro' => ['financeiro', 'dashboard'],
    'operacional' => ['operacional', 'orders.index'],
]);

test('logout ends the session and redirects to login', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('user deactivated during the session is logged out on the next request', function () {
    registerProfileHomeScreens();

    $user = User::factory()->financeiro()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->update(['is_active' => false]);

    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('authenticated route without login redirects to login', function () {
    registerProfileHomeScreens();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->get(route('home'))->assertRedirect(route('login'));
});
