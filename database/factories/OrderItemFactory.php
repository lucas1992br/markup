<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\Decimal;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    use GeneratesDecimals;

    /**
     * Define the model's default state: an item linked to a product, gross = quantity × unit price.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'listing_id' => null,
            'external_listing_code' => Str::upper(fake()->bothify('LST##########')),
            'external_sku' => Str::upper(fake()->bothify('???-#####')),
            'external_variation' => '',
            'quantity' => fake()->numberBetween(1, 5),
            'unit_price' => $this->money(1990, 19990),
            'gross_amount' => fn (array $attributes): string => Decimal::money(Decimal::mul($attributes['quantity'], $attributes['unit_price'])),
            'allocated_fees' => '0.00',
            'allocated_shipping' => '0.00',
            'allocated_discounts' => '0.00',
            'net_amount' => fn (array $attributes): string => Decimal::money(Decimal::sub(
                $attributes['gross_amount'],
                Decimal::add($attributes['allocated_fees'], $attributes['allocated_shipping'], $attributes['allocated_discounts']),
            )),
            'allocated_return_cost' => '0.00',
        ];
    }

    /**
     * Indicate that the item was not linked to any product yet (SKU não vinculado).
     */
    public function unlinked(): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => null,
            'listing_id' => null,
        ]);
    }

    /**
     * Link the item to the given product.
     */
    public function forProduct(Product $product): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => $product->id,
        ]);
    }
}
