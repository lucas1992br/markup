<?php

namespace App\Services\Profitability;

use App\Models\PricingParameter;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Margin evolution of a product (US-5.6): weighted MC % (`Σ MC ÷ Σ gross`, gross of orders without
 * revenue counting 0) per month, per marketplace and consolidated, plus the target margin of each
 * competence. Only linked items with a calculated margin count; months without sales stay `null`.
 */
class MarginEvolution
{
    public function __construct(private readonly WeightedAverages $weightedAverages) {}

    /**
     * The last `$months` months up to the month of `$until` (default: current month).
     */
    public function forProduct(Product $product, int $months = 12, ?CarbonInterface $until = null): MarginEvolutionResult
    {
        $months = max(1, $months);
        $lastMonth = CarbonImmutable::instance($until ?? Date::now())->startOfMonth();
        $firstMonth = $lastMonth->subMonths($months - 1);

        $monthList = [];
        for ($index = 0; $index < $months; $index++) {
            $monthList[] = $firstMonth->addMonths($index);
        }

        $keys = array_map(fn (CarbonImmutable $month): string => $month->format('Y-m'), $monthList);

        $base = $this->items($product, $firstMonth, $lastMonth->endOfMonth());

        $consolidated = (clone $base)
            ->selectRaw("to_char(orders.sold_at, 'YYYY-MM') as month")
            ->selectRaw('sum(case when order_statuses.generates_revenue then order_items.gross_amount else 0 end) as gross_amount')
            ->selectRaw('sum(order_items.contribution_margin) as contribution_margin_total')
            ->groupByRaw("to_char(orders.sold_at, 'YYYY-MM')")
            ->get()
            ->keyBy('month');

        $byMarketplaceRows = (clone $base)
            ->join('marketplace_accounts', 'marketplace_accounts.id', '=', 'orders.marketplace_account_id')
            ->join('marketplaces', 'marketplaces.id', '=', 'marketplace_accounts.marketplace_id')
            ->select('marketplaces.name as marketplace_name')
            ->selectRaw("to_char(orders.sold_at, 'YYYY-MM') as month")
            ->selectRaw('sum(case when order_statuses.generates_revenue then order_items.gross_amount else 0 end) as gross_amount')
            ->selectRaw('sum(order_items.contribution_margin) as contribution_margin_total')
            ->groupBy('marketplaces.name')
            ->groupByRaw("to_char(orders.sold_at, 'YYYY-MM')")
            ->orderBy('marketplaces.name')
            ->get();

        $byMarketplace = [];
        foreach ($byMarketplaceRows->groupBy('marketplace_name') as $name => $rows) {
            $byMarketplace[(string) $name] = $this->series($keys, $rows->keyBy('month')->all());
        }

        $targetMargins = PricingParameter::query()
            ->whereBetween('competence_month', [$firstMonth->toDateString(), $lastMonth->toDateString()])
            ->get()
            ->mapWithKeys(fn (PricingParameter $parameters): array => [$parameters->competence_month->format('Y-m') => $parameters->target_margin_rate]);

        return new MarginEvolutionResult(
            months: $monthList,
            consolidated: $this->series($keys, $consolidated->all()),
            byMarketplace: $byMarketplace,
            targetMargins: array_map(fn (string $key): ?string => $targetMargins->get($key), $keys),
        );
    }

    /**
     * Linked items of the product with a calculated margin sold in the window.
     */
    private function items(Product $product, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('order_statuses', 'order_statuses.id', '=', 'orders.order_status_id')
            ->where('order_items.product_id', $product->id)
            ->whereNotNull('order_items.contribution_margin')
            ->whereBetween('orders.sold_at', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Weighted MC % of each month key, `null` where there is no row.
     *
     * @param  list<string>  $keys
     * @param  array<string, stdClass>  $rowsByMonth
     * @return list<string|null>
     */
    private function series(array $keys, array $rowsByMonth): array
    {
        return array_map(function (string $key) use ($rowsByMonth): ?string {
            $row = $rowsByMonth[$key] ?? null;

            return $row === null
                ? null
                : $this->weightedAverages->marginRateFromTotals((string) $row->contribution_margin_total, (string) $row->gross_amount);
        }, $keys);
    }
}
