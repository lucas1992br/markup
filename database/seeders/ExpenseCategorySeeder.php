<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    /**
     * Seed the fixed expense categories, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            ExpenseCategory::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Aluguel', 'slug' => 'aluguel'],
            ['name' => 'Salários', 'slug' => 'salarios'],
            ['name' => 'Pró-labore', 'slug' => 'pro_labore'],
            ['name' => 'Contabilidade', 'slug' => 'contabilidade'],
            ['name' => 'Software/Assinaturas', 'slug' => 'software_assinaturas'],
            ['name' => 'Outros', 'slug' => 'outros'],
        ];
    }
}
