<?php

use App\Http\Controllers\HomeController;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Livewire\Mechanisms\HandleRouting\LivewirePageController;

/**
 * Route-name prefixes of the application areas registered in `routes/web.php`.
 *
 * @var list<string>
 */
const AREA_ROUTE_PREFIXES = ['dashboard', 'imports.', 'orders.', 'unlinked-skus.', 'profitability.', 'pricing.', 'catalog.', 'users.'];

/**
 * Named routes that belong to an application area.
 *
 * @return list<RouteDefinition>
 */
function areaRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route): bool => $route->getName() !== null
            && collect(AREA_ROUTE_PREFIXES)->contains(fn (string $prefix): bool => str_starts_with($route->getName(), $prefix)))
        ->values()
        ->all();
}

test('/ is the home route behind auth and active', function () {
    $home = Route::getRoutes()->getByName('home');

    expect($home)->not->toBeNull()
        ->and($home->uri())->toBe('/')
        ->and($home->getActionName())->toBe(HomeController::class)
        ->and($home->gatherMiddleware())->toContain('auth', 'active');
});

test('old welcome page and route are removed', function () {
    expect(View::exists('welcome'))->toBeFalse()
        ->and(Route::has('welcome'))->toBeFalse();
});

test('every area route is a full-page Livewire component behind auth, active and can:<permission>', function () {
    foreach (areaRoutes() as $route) {
        $middleware = $route->gatherMiddleware();

        expect($route->getActionName())->toBe(LivewirePageController::class, "{$route->getName()} is not a Livewire page")
            ->and($middleware)->toContain('auth', 'active')
            ->and(collect($middleware)->contains(fn (mixed $name): bool => is_string($name) && str_starts_with($name, 'can:')))
            ->toBeTrue("{$route->getName()} has no can:<permission> middleware");
    }

    expect(areaRoutes())->toBeArray();
});
