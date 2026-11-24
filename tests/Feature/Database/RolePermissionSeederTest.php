<?php

use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);
});

test('each role has exactly the permissions of the access matrix', function (string $role, array $permissions) {
    expect(Role::findByName($role)->permissions->pluck('name')->sort()->values()->all())
        ->toBe(collect($permissions)->sort()->values()->all());
})->with([
    'admin' => ['admin', [
        'manage-users', 'manage-accounts', 'manage-fees', 'manage-products', 'manage-listings', 'manage-imports', 'link-skus',
        'view-orders', 'view-margins', 'view-dashboard', 'view-analytics', 'manage-expenses', 'manage-pricing-parameters', 'use-pricing',
    ]],
    'financeiro' => ['financeiro', [
        'manage-fees', 'manage-imports', 'link-skus', 'view-orders', 'view-margins', 'view-dashboard', 'view-analytics',
        'manage-expenses', 'manage-pricing-parameters', 'use-pricing',
    ]],
    'operacional' => ['operacional', ['manage-products', 'manage-listings', 'link-skus', 'view-orders']],
]);

test('operacional cannot view margins', function () {
    expect(Role::findByName('operacional')->hasPermissionTo('view-margins'))->toBeFalse();
});

test('running the seeder twice does not duplicate roles or permissions', function () {
    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(14)
        ->and(Role::findByName('admin')->permissions()->count())->toBe(14);
});
