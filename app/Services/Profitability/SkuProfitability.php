<?php

namespace App\Services\Profitability;

/**
 * Aggregated profitability of one SKU (product) in a period — optionally broken down by
 * marketplace, when `marketplaceId`/`marketplaceName` are filled (US-5.2).
 *
 * Money values have 2 decimal places; `marginRate` is a fraction with 4 places. Averages are
 * always weighted: `marginPerUnit = Σ MC ÷ Σ units` and `marginRate = Σ MC ÷ Σ gross`, `null`
 * when the denominator is zero (e.g. only canceled orders).
 */
final readonly class SkuProfitability
{
    public function __construct(
        public int $productId,
        public string $sku,
        public string $name,
        public int $units,
        public string $grossAmount,
        public string $netAmount,
        public string $contributionMarginTotal,
        public ?string $marginPerUnit,
        public ?string $marginRate,
        public ?int $marketplaceId = null,
        public ?string $marketplaceName = null,
    ) {}
}
