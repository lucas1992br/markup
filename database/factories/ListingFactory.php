<?php

namespace Database\Factories;

use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Product;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Listing>
 */
class ListingFactory extends Factory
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
            'marketplace_account_id' => MarketplaceAccount::factory(),
            'listing_code' => Str::upper(fake()->unique()->bothify('LST##########')),
            'marketplace_sku' => Str::upper(fake()->bothify('???-#####')),
            'variation' => '',
            'current_price' => $this->money(1990, 49990),
        ];
    }
}
