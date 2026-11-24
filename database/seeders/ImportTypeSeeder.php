<?php

namespace Database\Seeders;

use App\Models\ImportType;
use Illuminate\Database\Seeder;

class ImportTypeSeeder extends Seeder
{
    /**
     * Seed the import types, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            ImportType::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string, is_active: bool}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Pedidos', 'slug' => 'pedidos', 'is_active' => true],
            ['name' => 'Repasses', 'slug' => 'repasses', 'is_active' => false],
        ];
    }
}
