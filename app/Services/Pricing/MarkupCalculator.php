<?php

namespace App\Services\Pricing;

use App\Models\PricingParameter;
use App\Support\Decimal;
use BcMath\Number;

/**
 * Markup of a cost (US-7.1, Key Concept "Markup"):
 *
 *   divisor     = 1 − (DF% + DV% + ML%)
 *   multiplier  = 1 ÷ divisor
 *   base price  = cost × multiplier
 *
 * where DV% = `tax_rate` + `other_variable_expense_rate` and ML% = `target_margin_rate` of the
 * competence. A divisor ≤ 0 makes the combination infeasible.
 */
class MarkupCalculator
{
    /**
     * Markup of the cost using the pricing parameters of a competence.
     *
     * @throws InfeasiblePricingException when the divisor is ≤ 0.
     */
    public function calculate(Number|string $cost, PricingParameter $parameters): Markup
    {
        return $this->forRates(
            cost: $cost,
            fixedExpenseRate: $parameters->fixed_expense_rate,
            variableExpenseRate: self::variableExpenseRate($parameters),
            targetMarginRate: $parameters->target_margin_rate,
        );
    }

    /**
     * Markup of the cost for the given rates (fractions, 0.1500 = 15%).
     *
     * @throws InfeasiblePricingException when the divisor is ≤ 0.
     */
    public function forRates(
        Number|string $cost,
        Number|string $fixedExpenseRate,
        Number|string $variableExpenseRate,
        Number|string $targetMarginRate,
    ): Markup {
        $divisor = Decimal::sub('1', Decimal::add($fixedExpenseRate, $variableExpenseRate, $targetMarginRate));

        if (Decimal::compare($divisor, '0') <= 0) {
            throw InfeasiblePricingException::forDivisor(Decimal::percent($divisor));
        }

        return new Markup(
            divisor: Decimal::percent($divisor),
            multiplier: Decimal::percent(Decimal::div('1', $divisor)),
            basePrice: Decimal::money(Decimal::div($cost, $divisor)),
        );
    }

    /**
     * DV% of the competence: tax rate plus the other variable expenses rate.
     */
    public static function variableExpenseRate(PricingParameter $parameters): string
    {
        return Decimal::percent(Decimal::add($parameters->tax_rate, $parameters->other_variable_expense_rate));
    }
}
