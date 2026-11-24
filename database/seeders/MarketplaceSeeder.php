<?php

namespace Database\Seeders;

use App\Models\Marketplace;
use Illuminate\Database\Seeder;

class MarketplaceSeeder extends Seeder
{
    /**
     * Seed the marketplaces, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            Marketplace::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Mercado Livre', 'slug' => 'mercado_livre'],
            ['name' => 'Shopee', 'slug' => 'shopee'],
            ['name' => 'TikTok Shop', 'slug' => 'tiktok_shop'],
        ];
    }
}
