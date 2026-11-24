<?php

namespace Database\Factories;

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketplaceFee>
 */
class MarketplaceFeeFactory extends Factory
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
            'marketplace_account_id' => MarketplaceAccount::factory(),
            'commission_rate' => $this->rate(1000, 2200),
            'fixed_fee' => $this->money(0, 800),
            'average_shipping' => $this->money(0, 2500),
            'effective_from' => now()->startOfMonth()->subMonths(fake()->unique()->numberBetween(0, 239))->toDateString(),
        ];
    }
}
