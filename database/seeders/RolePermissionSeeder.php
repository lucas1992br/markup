<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    public const array PERMISSIONS = [
        'manage-users',
        'manage-accounts',
        'manage-fees',
        'manage-products',
        'manage-listings',
        'manage-imports',
        'link-skus',
        'view-orders',
        'view-margins',
        'view-dashboard',
        'view-analytics',
        'manage-expenses',
        'manage-pricing-parameters',
        'use-pricing',
    ];

    /**
     * Permissions granted to each non-admin role; `admin` receives every permission.
     *
     * @var array<string, list<string>>
     */
    public const array ROLE_PERMISSIONS = [
        'financeiro' => [
            'manage-fees',
            'manage-imports',
            'link-skus',
            'view-orders',
            'view-margins',
            'view-dashboard',
            'view-analytics',
            'manage-expenses',
            'manage-pricing-parameters',
            'use-pricing',
        ],
        'operacional' => [
            'manage-products',
            'manage-listings',
            'link-skus',
            'view-orders',
        ],
    ];

    /**
     * Seed roles and permissions idempotently, syncing each role to the access matrix.
     *
     * Permissions are synced as model instances and the cache is reset explicitly because
     * DatabaseSeeder mutes model events, which spatie relies on to flush its cache.
     */
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $permissions = collect(self::PERMISSIONS)
            ->mapWithKeys(fn (string $name): array => [$name => Permission::findOrCreate($name, 'web')]);

        $registrar->forgetCachedPermissions();

        Role::findOrCreate('admin', 'web')->syncPermissions($permissions->values());

        foreach (self::ROLE_PERMISSIONS as $role => $rolePermissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions->only($rolePermissions)->values());
        }

        $registrar->forgetCachedPermissions();
    }
}
