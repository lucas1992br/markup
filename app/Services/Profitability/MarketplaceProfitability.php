<?php

namespace App\Services\Profitability;

/**
 * Contribution margin of one marketplace in a period, over the items with a calculated margin:
 * `marginRate = Σ MC ÷ Σ gross` (fraction with 4 places, `null` without gross).
 */
final readonly class MarketplaceProfitability
{
    public function __construct(
        public int $marketplaceId,
        public string $marketplaceName,
        public string $grossAmount,
        public string $contributionMarginTotal,
        public ?string $marginRate,
    ) {}
}
