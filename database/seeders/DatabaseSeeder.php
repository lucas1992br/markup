<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: lookups, roles and permissions, then the initial admin.
     */
    public function run(): void
    {
        $this->call([
            MarketplaceSeeder::class,
            OrderStatusSeeder::class,
            ReconciliationStatusSeeder::class,
            ImportTypeSeeder::class,
            ImportStatusSeeder::class,
            ExpenseCategorySeeder::class,
            RolePermissionSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}
