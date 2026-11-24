<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductComponent>
 */
class ProductComponentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kit_product_id' => Product::factory()->state(['is_kit' => true]),
            'component_product_id' => Product::factory(),
            'quantity' => fake()->numberBetween(1, 3),
        ];
    }
}
