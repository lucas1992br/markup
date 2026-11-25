<?php

namespace App\Services\Profitability;

/**
 * Items of a period left out of the SKU lines: unlinked items (no product) and linked items
 * "aguardando parâmetros" (no contribution margin yet). Gross amounts count only orders that
 * generate revenue.
 */
final readonly class PendingProfitability
{
    public function __construct(
        public int $unlinkedItemsCount,
        public string $unlinkedGrossAmount,
        public int $awaitingParametersItemsCount,
        public string $awaitingParametersGrossAmount,
    ) {}

    /**
     * Whether there is any item left out of the report.
     */
    public function hasPending(): bool
    {
        return $this->unlinkedItemsCount > 0 || $this->awaitingParametersItemsCount > 0;
    }
}
