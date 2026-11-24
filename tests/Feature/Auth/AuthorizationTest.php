<?php

use App\Models\User;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Protected GET routes of the application: named routes guarded by `can:<permission>`,
 * without required parameters, mapped to that permission.
 *
 * @return array<string, string>
 */
function protectedPageRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route): bool => $route->getName() !== null
            && in_array('GET', $route->methods(), true)
            && $route->parameterNames() === [])
        ->mapWithKeys(function (RouteDefinition $route): array {
            $permission = collect($route->gatherMiddleware())
                ->first(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'can:'));

            return $permission === null ? [] : [$route->getName() => Str::after($permission, 'can:')];
        })
        ->all();
}

test('each profile gets 200 or 403 on every protected page according to the permission matrix', function (string $role) {
    $user = User::factory()->{$role}()->create();

    $routes = protectedPageRoutes();

    expect($routes)->toHaveKey('users.index');

    foreach ($routes as $routeName => $permission) {
        $expectedStatus = $user->can($permission) ? 200 : 403;

        $this->actingAs($user)
            ->get(route($routeName))
            ->assertStatus($expectedStatus);
    }
})->with(['admin', 'financeiro', 'operacional']);

test('operacional on users.index gets 403', function () {
    $this->actingAs(User::factory()->operacional()->create())
        ->get(route('users.index'))
        ->assertForbidden();
});

test('forbidden access shows the pt_BR "Acesso negado" page with a link to the home screen', function () {
    Route::middleware(['web', 'auth', 'active', 'can:view-margins'])
        ->get('/stub/margens', fn (): string => 'Margens')
        ->name('stub.margins');

    $this->actingAs(User::factory()->operacional()->create())
        ->get('/stub/margens')
        ->assertForbidden()
        ->assertSee('Acesso negado')
        ->assertSee('Ir para a tela inicial')
        ->assertSee(route('home'), false);
});

test('spatie role and permission middlewares are registered', function (string $middleware, string $role, int $expectedStatus) {
    Route::middleware(['web', 'auth', 'active', $middleware])
        ->get('/stub/protected', fn (): string => 'Área protegida')
        ->name('stub.protected');

    $this->actingAs(User::factory()->{$role}()->create())
        ->get('/stub/protected')
        ->assertStatus($expectedStatus);
})->with([
    'role:admin allows admin' => ['role:admin', 'admin', 200],
    'role:admin denies financeiro' => ['role:admin', 'financeiro', 403],
    'permission:view-margins allows financeiro' => ['permission:view-margins', 'financeiro', 200],
    'permission:view-margins denies operacional' => ['permission:view-margins', 'operacional', 403],
]);
