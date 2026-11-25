<?php

namespace App\Services\Profitability;

/**
 * One SKU in the ABC curve: its profitability line, class, share of the total MC and accumulated
 * share (fractions with 4 places). `isNegativeMargin` flags SKUs whose MC total is negative —
 * they are always C.
 */
final readonly class AbcCurveItem
{
    public function __construct(
        public SkuProfitability $line,
        public AbcClass $class,
        public string $share,
        public string $cumulativeShare,
        public bool $isNegativeMargin,
    ) {}
}
