<?php

namespace App\Services\Pricing;

use App\Models\Listing;

/**
 * Margin deviation of a listing in a competence (US-7.2).
 *
 * `cost` (product cost + packaging) and prices are money values with 2 places; `realMargin`,
 * `targetMargin` and `deviation` are fractions with 4 places. When the listing has no current
 * price, its account no fee, the competence no parameters or the kit no components, the margin
 * values are `null` and {@see warning()} explains why.
 */
final readonly class MarginDeviation
{
    public const string MISSING_PRICE_MESSAGE = 'Anúncio sem preço atual';

    public const string MISSING_COST_MESSAGE = 'Kit sem componentes';

    public function __construct(
        public Listing $listing,
        public ?string $currentPrice,
        public ?string $cost,
        public SuggestedPrice $suggestedPrice,
        public ?string $realMargin = null,
        public ?string $targetMargin = null,
        public ?string $deviation = null,
        public bool $missingPrice = false,
        public bool $missingCost = false,
    ) {}

    /**
     * Whether the real margin and the deviation were calculated.
     */
    public function isAvailable(): bool
    {
        return $this->deviation !== null;
    }

    /**
     * Whether the real margin is below the target margin (negative deviation).
     */
    public function isBelowTarget(): bool
    {
        return $this->deviation !== null && str_starts_with($this->deviation, '-');
    }

    /**
     * Warning shown instead of the margin values, if any.
     */
    public function warning(): ?string
    {
        return match (true) {
            $this->suggestedPrice->missingParameters => SuggestedPrice::MISSING_PARAMETERS_MESSAGE,
            $this->suggestedPrice->missingFee => SuggestedPrice::MISSING_FEE_MESSAGE,
            $this->missingCost => self::MISSING_COST_MESSAGE,
            $this->missingPrice => self::MISSING_PRICE_MESSAGE,
            default => null,
        };
    }
}
