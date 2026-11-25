<?php

namespace App\Services\Pricing;

use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Support\Decimal;
use BcMath\Number;

/**
 * Suggested price per store account (US-7.1, Key Concept "Preço sugerido por marketplace"):
 *
 *   price = (cost + packaging + fixed_fee + average_shipping) ÷ (1 − DF% − DV% − commission% − ML%)
 *
 * with DV% = `tax_rate` + `other_variable_expense_rate`. A divisor ≤ 0 makes the combination
 * infeasible and no price is calculated. Marketplace fees are used only for this simulation,
 * never for the real profitability.
 */
class SuggestedPriceCalculator
{
    /**
     * Suggested price of the cost/packaging in the account whose fees are given.
     */
    public function forAccount(
        Number|string $cost,
        Number|string $packaging,
        ?PricingParameter $parameters,
        ?MarketplaceFee $fee,
    ): SuggestedPrice {
        if ($parameters === null || $fee === null) {
            return new SuggestedPrice(missingFee: $fee === null, missingParameters: $parameters === null);
        }

        $divisor = Decimal::sub('1', Decimal::add(
            $parameters->fixed_expense_rate,
            MarkupCalculator::variableExpenseRate($parameters),
            $fee->commission_rate,
            $parameters->target_margin_rate,
        ));

        if (Decimal::compare($divisor, '0') <= 0) {
            return new SuggestedPrice(divisor: Decimal::percent($divisor), infeasible: true);
        }

        $totalCost = Decimal::add($cost, $packaging, $fee->fixed_fee, $fee->average_shipping);

        return new SuggestedPrice(
            price: Decimal::money(Decimal::div($totalCost, $divisor)),
            divisor: Decimal::percent($divisor),
        );
    }
}
