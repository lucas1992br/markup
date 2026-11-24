<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class LookupSeeder extends Seeder
{
    /**
     * Seed every lookup table (marketplaces, statuses, import types and expense categories).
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
        ]);
    }
}
