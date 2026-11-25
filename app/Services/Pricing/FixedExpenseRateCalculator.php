<?php

namespace App\Services\Pricing;

use App\Models\FixedExpense;
use App\Models\Order;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Calculates the fixed expense rate (DF%) of a competence (US-6.3):
 *
 *   DF% = Σ fixed expenses of the competence ÷ average gross revenue of the previous months with revenue
 *
 * Only the `config('pricing.fixed_expense_rate_window_months')` calendar months right before the
 * competence are considered; months without revenue are skipped, and orders whose status does not
 * generate revenue (canceled/returned) never count. Without any previous month with revenue the
 * rate is unavailable (`null`) and must be typed manually.
 */
class FixedExpenseRateCalculator
{
    /**
     * Calculated DF% (fraction with 4 places) of the competence, or null without revenue history.
     */
    public function calculate(CarbonInterface $month): ?string
    {
        return $this->basis($month)->rate;
    }

    /**
     * Calculated DF% together with its basis: total expenses, months used and average revenue.
     */
    public function basis(CarbonInterface $month): FixedExpenseRateBasis
    {
        $competence = CarbonImmutable::instance($month)->startOfMonth();
        $windowMonths = max(1, (int) config('pricing.fixed_expense_rate_window_months', 6));

        $totalExpenses = Decimal::money(Decimal::add(
            '0',
            ...FixedExpense::query()->forCompetence($competence)->pluck('amount')->all(),
        ));

        $monthsUsed = [];
        $totalRevenue = Decimal::of('0');

        for ($offset = 1; $offset <= $windowMonths; $offset++) {
            $previous = $competence->subMonthsNoOverflow($offset);
            $revenue = $this->grossRevenueOf($previous);

            if (Decimal::compare($revenue, '0') > 0) {
                $monthsUsed[] = $previous;
                $totalRevenue = $totalRevenue->add(Decimal::of($revenue));
            }
        }

        if ($monthsUsed === []) {
            return new FixedExpenseRateBasis($totalExpenses, [], null, null, $windowMonths);
        }

        $averageRevenue = Decimal::div($totalRevenue, count($monthsUsed));

        return new FixedExpenseRateBasis(
            totalExpenses: $totalExpenses,
            monthsUsed: $monthsUsed,
            averageRevenue: Decimal::money($averageRevenue),
            rate: Decimal::percent(Decimal::div($totalExpenses, $averageRevenue)),
            windowMonths: $windowMonths,
        );
    }

    /**
     * Gross revenue (Σ `gross_amount`) of the revenue-generating orders sold in the month.
     */
    private function grossRevenueOf(CarbonImmutable $month): string
    {
        $sum = Order::query()
            ->generatingRevenue()
            ->soldBetween($month->startOfMonth(), $month->endOfMonth())
            ->sum('gross_amount');

        return Decimal::money((string) $sum);
    }
}
