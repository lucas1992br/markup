<?php

namespace App\Services\Pricing;

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use Carbon\CarbonInterface;

/**
 * Resolves the fee configuration in force for a store account on a given date: the one
 * with the most recent `effective_from` on or before that date.
 */
class MarketplaceFeeResolver
{
    /**
     * Fees in force for the account on the date, or null when none was effective yet.
     */
    public function forAccount(MarketplaceAccount $account, CarbonInterface $date): ?MarketplaceFee
    {
        return $account->fees()
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')
            ->first();
    }
}
