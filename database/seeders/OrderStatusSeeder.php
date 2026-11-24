<?php

namespace Database\Seeders;

use App\Models\OrderStatus;
use Illuminate\Database\Seeder;

class OrderStatusSeeder extends Seeder
{
    /**
     * Seed the order statuses, matching existing rows by slug so it can run repeatedly.
     */
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            OrderStatus::updateOrCreate(['slug' => $row['slug']], $row);
        }
    }

    /**
     * @return array<int, array{name: string, slug: string, generates_revenue: bool}>
     */
    private function rows(): array
    {
        return [
            ['name' => 'Pago', 'slug' => 'pago', 'generates_revenue' => true],
            ['name' => 'Enviado', 'slug' => 'enviado', 'generates_revenue' => true],
            ['name' => 'Entregue', 'slug' => 'entregue', 'generates_revenue' => true],
            ['name' => 'Cancelado', 'slug' => 'cancelado', 'generates_revenue' => false],
            ['name' => 'Devolvido', 'slug' => 'devolvido', 'generates_revenue' => false],
        ];
    }
}
