<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\ImportError;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportError>
 */
class ImportErrorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'import_id' => Import::factory(),
            'row_number' => fake()->numberBetween(2, 500),
            'message' => 'Valor bruto ausente.',
            'row_data' => ['pedido' => fake()->numerify('#########'), 'valor' => null],
        ];
    }
}
