<?php

namespace App\Services\Costs;

use App\Models\Product;
use App\Models\ProductCost;
use App\Support\Decimal;
use BcMath\Number;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Resolves the cost of a product on a given date.
 *
 * - Simple product: the `product_costs` row with the most recent `effective_from` on or
 *   before the date; without any earlier history, `products.replacement_cost`.
 * - Kit: Σ (cost of each component on the date × quantity).
 *
 * Every returned value is a money string with 2 decimal places.
 */
class ProductCostResolver
{
    /**
     * Cost of the product on the given date.
     *
     * @throws KitWithoutComponentsException when the product is a kit without components.
     */
    public function costAt(Product $product, CarbonInterface $date): string
    {
        if ($product->is_kit) {
            return $this->sumComponents($product, fn (Product $component): string => $this->costAt($component, $date));
        }

        /** @var ProductCost|null $cost */
        $cost = $product->costs()
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')
            ->first();

        return Decimal::money($cost === null ? $product->replacement_cost : $cost->cost);
    }

    /**
     * Current cost of the product: `replacement_cost` for simple products and the weighted
     * sum of the components' `replacement_cost` for kits. Uses the eager-loaded components
     * when available, so listings do not run one query per row.
     *
     * @throws KitWithoutComponentsException when the product is a kit without components.
     */
    public function currentCost(Product $product): string
    {
        if ($product->is_kit) {
            return $this->sumComponents($product, fn (Product $component): string => $this->currentCost($component));
        }

        return Decimal::money($product->replacement_cost);
    }

    /**
     * Current cost of a set of components (Σ current cost × quantity), used to preview the
     * cost of a kit while it is being edited. Unknown product ids are ignored.
     *
     * @param  array<int, int>  $quantitiesByProductId
     */
    public function currentCostOfComponents(array $quantitiesByProductId): string
    {
        $total = new Number('0');

        if ($quantitiesByProductId === []) {
            return Decimal::money($total);
        }

        $products = Product::query()->with('components')->findMany(array_keys($quantitiesByProductId));

        foreach ($products as $product) {
            $total = $total->add(Decimal::mul($this->currentCost($product), $quantitiesByProductId[$product->id]));
        }

        return Decimal::money($total);
    }

    /**
     * Current packaging cost of the product (the kit's own packaging, for kits).
     */
    public function packagingCost(Product $product): string
    {
        return Decimal::money($product->packaging_cost);
    }

    /**
     * Weighted sum of the kit components using the given per-component cost.
     *
     * @param  callable(Product): string  $componentCost
     *
     * @throws KitWithoutComponentsException when the kit has no components.
     */
    private function sumComponents(Product $kit, callable $componentCost): string
    {
        /** @var Collection<int, Product> $components */
        $components = $kit->relationLoaded('components') ? $kit->components : $kit->components()->get();

        if ($components->isEmpty()) {
            throw KitWithoutComponentsException::for($kit);
        }

        $total = new Number('0');

        foreach ($components as $component) {
            $total = $total->add(Decimal::mul($componentCost($component), (int) $component->pivot?->quantity));
        }

        return Decimal::money($total);
    }
}
