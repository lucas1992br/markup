<?php

namespace Database\Seeders;

use App\Models\ReconciliationStatus;
use Illuminate\Database\Seeder;

class ReconciliationStatusSeeder extends Seeder
{
    /**
     * Seed the reconciliation statuses, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            ReconciliationStatus::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Pendente', 'slug' => 'pendente'],
            ['name' => 'Conciliado', 'slug' => 'conciliado'],
            ['name' => 'Divergente', 'slug' => 'divergente'],
            ['name' => 'Não creditado', 'slug' => 'nao_creditado'],
        ];
    }
}
