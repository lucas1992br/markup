<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCost;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductCost>
 */
class ProductCostFactory extends Factory
{
    use GeneratesDecimals;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'cost' => $this->money(500, 20000),
            'effective_from' => fake()->unique()->dateTimeBetween('-3 years')->format('Y-m-d'),
        ];
    }
}
