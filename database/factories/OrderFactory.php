<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Support\Decimal;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    use GeneratesDecimals;

    /**
     * Define the model's default state: a paid order whose expected net is gross minus fees, shipping and discounts.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'marketplace_account_id' => MarketplaceAccount::factory(),
            'order_code' => fake()->unique()->numerify('##############'),
            'sold_at' => fake()->dateTimeBetween('-6 months')->format('Y-m-d'),
            'order_status_id' => fn (): int => OrderStatus::fromSlug(OrderStatus::PAID)->id,
            'gross_amount' => $this->money(5000, 50000),
            'fees' => fn (array $attributes): string => Decimal::money(Decimal::mul($attributes['gross_amount'], $this->rate(1000, 2000))),
            'seller_shipping' => $this->money(0, 2000),
            'other_discounts' => '0.00',
            'expected_net_amount' => fn (array $attributes): string => Decimal::money(Decimal::sub(
                $attributes['gross_amount'],
                Decimal::add($attributes['fees'], $attributes['seller_shipping'], $attributes['other_discounts']),
            )),
            'return_cost' => '0.00',
            'import_id' => fn (array $attributes): int => Import::factory()->create([
                'marketplace_account_id' => $attributes['marketplace_account_id'],
            ])->id,
        ];
    }

    /**
     * Indicate that the order was canceled (no revenue).
     */
    public function canceled(): static
    {
        return $this->state(fn (array $attributes) => [
            'order_status_id' => OrderStatus::fromSlug(OrderStatus::CANCELED)->id,
        ]);
    }

    /**
     * Indicate that the order was returned (no revenue, with a return cost).
     */
    public function returned(): static
    {
        return $this->state(fn (array $attributes) => [
            'order_status_id' => OrderStatus::fromSlug(OrderStatus::RETURNED)->id,
            'return_cost' => $this->money(1000, 3000),
        ]);
    }

    /**
     * Sell the order (and its import) through the given store account.
     */
    public function forAccount(MarketplaceAccount $account): static
    {
        return $this->state(fn (array $attributes) => [
            'marketplace_account_id' => $account->id,
        ]);
    }
}
