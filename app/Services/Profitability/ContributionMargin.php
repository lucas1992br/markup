<?php

namespace App\Services\Profitability;

/**
 * Result of the contribution margin of an order item. Money values have 2 decimal places and
 * the margin rate (MC%) is a fraction with 4 decimal places, `null` when the gross is zero.
 */
final readonly class ContributionMargin
{
    public function __construct(
        public string $taxAmount,
        public string $contributionMargin,
        public ?string $marginRate,
    ) {}
}
