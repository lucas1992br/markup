<?php

namespace App\Services\Profitability;

/**
 * Overall totals of a period: gross and net amounts of the orders that generate revenue, the
 * contribution margin of the items already calculated and the weighted MC% (`null` without gross).
 */
final readonly class ProfitabilityTotals
{
    public function __construct(
        public string $grossAmount,
        public string $netAmount,
        public string $contributionMarginTotal,
        public ?string $marginRate,
    ) {}
}
