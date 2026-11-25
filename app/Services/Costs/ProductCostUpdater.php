<?php

namespace App\Services\Costs;

use App\Models\Product;
use App\Models\ProductCost;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Records a product cost effective from a date in `product_costs` and keeps
 * `products.replacement_cost` mirroring the most recent history row.
 *
 * Order items keep their own cost snapshot and are never touched here.
 */
class ProductCostUpdater
{
    /**
     * Store the cost effective from the given date (updating the row of the same date, if any)
     * and sync `replacement_cost` when this is the most recent effective date.
     */
    public function update(Product $product, string $cost, CarbonInterface $effectiveFrom): ProductCost
    {
        $cost = Decimal::money($cost);
        $effectiveDate = $effectiveFrom->toDateString();

        return DB::transaction(function () use ($product, $cost, $effectiveDate): ProductCost {
            $productCost = $product->costs()
                ->whereDate('effective_from', $effectiveDate)
                ->first() ?? new ProductCost(['product_id' => $product->id, 'effective_from' => $effectiveDate]);

            $productCost->cost = $cost;
            $productCost->save();

            $hasLaterCost = $product->costs()
                ->whereDate('effective_from', '>', $effectiveDate)
                ->exists();

            if (! $hasLaterCost && Decimal::compare($product->replacement_cost, $cost) !== 0) {
                $product->replacement_cost = $cost;
                $product->save();
            }

            return $productCost;
        });
    }
}
