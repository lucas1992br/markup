<?php

namespace App\Services\Profitability;

use Carbon\CarbonImmutable;

/**
 * Monthly weighted MC % of a product (US-5.6), one point per month, oldest first. Every series is
 * aligned with `months`; a month without sales is `null` (a gap), never 0. Rates are fractions with
 * 4 places; `targetMargins` holds the target margin of each competence (`null` when the
 * competence has no pricing parameters).
 */
final readonly class MarginEvolutionResult
{
    /**
     * @param  list<CarbonImmutable>  $months
     * @param  list<string|null>  $consolidated
     * @param  array<string, list<string|null>>  $byMarketplace  keyed by marketplace name
     * @param  list<string|null>  $targetMargins
     */
    public function __construct(
        public array $months,
        public array $consolidated,
        public array $byMarketplace,
        public array $targetMargins,
    ) {}

    /**
     * Whether the product had any sale with a calculated MC % in the window.
     */
    public function hasSales(): bool
    {
        return array_filter($this->consolidated, fn (?string $rate): bool => $rate !== null) !== [];
    }
}
