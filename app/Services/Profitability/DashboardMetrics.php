<?php

namespace App\Services\Profitability;

use App\Models\Listing;
use App\Services\Catalog\UnlinkedSkuGroups;
use App\Services\Pricing\MarginDeviation;
use App\Services\Pricing\MarginDeviationCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Dashboard indicators of a month (US-5.3), built on {@see ProfitabilityReport} for every account:
 * gross and net amounts and MC total; MC % by marketplace; top 10 SKUs by MC total and the 10
 * worst MC %; how many products have some listing below the target margin of the competence
 * ({@see MarginDeviationCalculator}); and how many unlinked SKU groups are pending.
 */
class DashboardMetrics
{
    /** Size of the top/worst SKU lists. */
    public const int LIST_SIZE = 10;

    public function __construct(
        private readonly ProfitabilityReport $report,
        private readonly MarginDeviationCalculator $deviationCalculator,
        private readonly UnlinkedSkuGroups $unlinkedSkuGroups,
    ) {}

    /**
     * Indicators of the month containing the given date.
     */
    public function forMonth(CarbonInterface $month): DashboardSummary
    {
        $from = CarbonImmutable::instance($month)->startOfMonth();
        $to = $from->endOfMonth();

        $totals = $this->report->totals($from, $to);

        return new DashboardSummary(
            month: $from,
            grossAmount: $totals->grossAmount,
            netAmount: $totals->netAmount,
            contributionMarginTotal: $totals->contributionMarginTotal,
            marginRate: $totals->marginRate,
            marginRateByMarketplace: $this->report->byMarketplace($from, $to),
            topSkus: $this->report->bySku($from, $to, sortColumn: 'contribution_margin_total', direction: 'desc', limit: self::LIST_SIZE),
            worstSkus: $this->report->bySku($from, $to, sortColumn: 'margin_rate', direction: 'asc', limit: self::LIST_SIZE)
                ->filter(fn (SkuProfitability $line): bool => $line->marginRate !== null)
                ->values(),
            productsBelowTargetCount: $this->productsBelowTargetCount($from),
            unlinkedGroupsCount: $this->unlinkedSkuGroups->count(),
        );
    }

    /**
     * Number of distinct products with at least one listing whose real margin is below the
     * target margin of the competence (negative deviation).
     */
    private function productsBelowTargetCount(CarbonImmutable $month): int
    {
        $listings = Listing::query()
            ->whereNotNull('current_price')
            ->with(['product.components', 'marketplaceAccount'])
            ->get();

        return $this->deviationCalculator->forListings($listings, $month)
            ->filter(fn (MarginDeviation $deviation): bool => $deviation->isBelowTarget())
            ->map(fn (MarginDeviation $deviation): int => $deviation->listing->product_id)
            ->unique()
            ->count();
    }
}
