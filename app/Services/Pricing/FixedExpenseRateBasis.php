<?php

namespace App\Services\Pricing;

use Carbon\CarbonImmutable;

/**
 * Basis of the calculated DF% of a competence, shown on the parameters screen.
 *
 * `rate` (fraction, 4 places) and `averageRevenue` (money) are `null` when no previous month
 * of the window had revenue.
 */
final readonly class FixedExpenseRateBasis
{
    /**
     * @param  list<CarbonImmutable>  $monthsUsed  previous competences with revenue that entered the average, most recent first
     */
    public function __construct(
        public string $totalExpenses,
        public array $monthsUsed,
        public ?string $averageRevenue,
        public ?string $rate,
        public int $windowMonths,
    ) {}

    /**
     * Whether there was revenue history to calculate the rate.
     */
    public function isAvailable(): bool
    {
        return $this->rate !== null;
    }
}
