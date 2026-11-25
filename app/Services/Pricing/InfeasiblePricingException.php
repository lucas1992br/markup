<?php

namespace App\Services\Pricing;

use RuntimeException;

/**
 * Thrown when the percentages of a pricing combination add up to 100% or more, leaving a markup
 * divisor ≤ 0: no price can cover them.
 */
class InfeasiblePricingException extends RuntimeException
{
    /**
     * Build the exception for the given (non-positive) divisor.
     */
    public static function forDivisor(string $divisor): self
    {
        return new self("Combinação inviável: a soma dos percentuais é igual ou maior que 100% (divisor {$divisor}).");
    }
}
