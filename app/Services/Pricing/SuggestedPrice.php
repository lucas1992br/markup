<?php

namespace App\Services\Pricing;

/**
 * Suggested price of a product in a store account (money, 2 places), or the reason it could
 * not be calculated: the combination is infeasible (divisor ≤ 0), the account has no fee in
 * force or the competence has no pricing parameters.
 */
final readonly class SuggestedPrice
{
    public const string INFEASIBLE_MESSAGE = 'Combinação inviável';

    public const string MISSING_FEE_MESSAGE = 'Conta sem taxa cadastrada';

    public const string MISSING_PARAMETERS_MESSAGE = 'Competência sem parâmetros';

    public function __construct(
        public ?string $price = null,
        public ?string $divisor = null,
        public bool $infeasible = false,
        public bool $missingFee = false,
        public bool $missingParameters = false,
    ) {}

    /**
     * Whether a price was calculated.
     */
    public function isAvailable(): bool
    {
        return $this->price !== null;
    }

    /**
     * Warning shown instead of the price (missing parameters first, then fee, then infeasibility).
     */
    public function warning(): ?string
    {
        return match (true) {
            $this->missingParameters => self::MISSING_PARAMETERS_MESSAGE,
            $this->missingFee => self::MISSING_FEE_MESSAGE,
            $this->infeasible => self::INFEASIBLE_MESSAGE,
            default => null,
        };
    }
}
