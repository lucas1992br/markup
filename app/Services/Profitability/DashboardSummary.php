<?php

namespace App\Services\Profitability;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Indicators of the month shown on the dashboard (US-5.3). Money values have 2 decimal places and
 * rates are fractions with 4 places; a month without orders has zeros and empty lists.
 */
final readonly class DashboardSummary
{
    /**
     * @param  Collection<int, MarketplaceProfitability>  $marginRateByMarketplace
     * @param  Collection<int, SkuProfitability>  $topSkus  top 10 by MC total
     * @param  Collection<int, SkuProfitability>  $worstSkus  10 worst MC %
     */
    public function __construct(
        public CarbonImmutable $month,
        public string $grossAmount,
        public string $netAmount,
        public string $contributionMarginTotal,
        public ?string $marginRate,
        public Collection $marginRateByMarketplace,
        public Collection $topSkus,
        public Collection $worstSkus,
        public int $productsBelowTargetCount,
        public int $unlinkedGroupsCount,
    ) {}
}
