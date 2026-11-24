<?php

namespace Database\Factories;

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketplaceAccount>
 */
class MarketplaceAccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'marketplace_id' => fn (): int => Marketplace::fromSlug(fake()->randomElement([
                Marketplace::MERCADO_LIVRE,
                Marketplace::SHOPEE,
                Marketplace::TIKTOK_SHOP,
            ]))->id,
            'store_name' => fake()->unique()->company(),
            'is_active' => true,
        ];
    }

    /**
     * Place the account on the marketplace with the given slug.
     */
    public function forMarketplace(string $marketplaceSlug): static
    {
        return $this->state(fn (array $attributes) => [
            'marketplace_id' => Marketplace::fromSlug($marketplaceSlug)->id,
        ]);
    }

    /**
     * Indicate that the account is disabled.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
