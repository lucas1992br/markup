<?php

namespace App\Services\Profitability;

/**
 * Totals of one store account in a period: gross and net amounts of the imported orders that
 * generate revenue (what the marketplace report shows) and the contribution margin of its items.
 */
final readonly class AccountProfitability
{
    public function __construct(
        public int $accountId,
        public string $storeName,
        public string $marketplaceName,
        public int $ordersCount,
        public string $grossAmount,
        public string $netAmount,
        public string $contributionMarginTotal,
    ) {}
}
