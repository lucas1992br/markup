<?php

namespace Database\Seeders;

use App\Models\ImportStatus;
use Illuminate\Database\Seeder;

class ImportStatusSeeder extends Seeder
{
    /**
     * Seed the import statuses, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            ImportStatus::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string, is_final: bool}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Pendente', 'slug' => 'pendente', 'is_final' => false],
            ['name' => 'Processando', 'slug' => 'processando', 'is_final' => false],
            ['name' => 'Concluída', 'slug' => 'concluida', 'is_final' => true],
            ['name' => 'Concluída com erros', 'slug' => 'concluida_com_erros', 'is_final' => true],
            ['name' => 'Falhou', 'slug' => 'falhou', 'is_final' => true],
        ];
    }
}
