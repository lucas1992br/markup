<?php

namespace Database\Factories;

use App\Models\Product;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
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
            'sku' => Str::upper(fake()->unique()->bothify('???-#####')),
            'name' => rtrim(fake()->sentence(3), '.'),
            'replacement_cost' => $this->money(500, 20000),
            'packaging_cost' => $this->money(50, 500),
            'is_kit' => false,
            'is_active' => true,
        ];
    }

    /**
     * Make the product a kit composed of the given number of new component products.
     */
    public function kit(int $componentCount = 2): static
    {
        return $this->state(fn (array $attributes) => [
            'is_kit' => true,
        ])->afterCreating(function (Product $kit) use ($componentCount): void {
            if ($componentCount === 0) {
                return;
            }

            $components = Product::factory()->count($componentCount)->create();

            $kit->components()->attach(
                $components->mapWithKeys(fn (Product $component): array => [
                    $component->id => ['quantity' => fake()->numberBetween(1, 3)],
                ])->all()
            );
        });
    }

    /**
     * Indicate that the product is discontinued.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
