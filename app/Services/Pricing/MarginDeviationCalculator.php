<?php

namespace App\Services\Pricing;

use App\Models\Listing;
use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Costs\ProductCostResolver;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Real margin and deviation of a listing (US-7.2, Key Concept "Margem real / desvio"):
 *
 *   real margin = 1 − (cost ÷ current_price) − DF% − DV% − commission%
 *   deviation   = real margin − ML%
 *
 * The cost is the product's current cost (kits through {@see ProductCostResolver}) plus its
 * packaging; the commission is the account fee in force at the end of the competence. The
 * account's suggested price ({@see SuggestedPriceCalculator}) comes along for comparison.
 */
class MarginDeviationCalculator
{
    public function __construct(
        private readonly ProductCostResolver $costResolver,
        private readonly MarketplaceFeeResolver $feeResolver,
        private readonly SuggestedPriceCalculator $suggestedPriceCalculator,
    ) {}

    /**
     * Margin deviation of the listing in the competence containing the given date.
     */
    public function forListing(Listing $listing, CarbonInterface $competence): MarginDeviation
    {
        $month = CarbonImmutable::instance($competence)->startOfMonth();

        return $this->calculate(
            $listing,
            PricingParameter::findForCompetence($month),
            $this->feeResolver->forAccount($listing->marketplaceAccount, $month->endOfMonth()),
        );
    }

    /**
     * Margin deviation of many listings, loading the parameters once and the fee once per account.
     *
     * @param  iterable<Listing>  $listings
     * @return Collection<int, MarginDeviation>
     */
    public function forListings(iterable $listings, CarbonInterface $competence): Collection
    {
        $month = CarbonImmutable::instance($competence)->startOfMonth();
        $parameters = PricingParameter::findForCompetence($month);

        /** @var array<int, MarketplaceFee|null> $feesByAccount */
        $feesByAccount = [];
        $deviations = [];

        foreach ($listings as $listing) {
            $accountId = $listing->marketplace_account_id;

            if (! array_key_exists($accountId, $feesByAccount)) {
                $feesByAccount[$accountId] = $this->feeResolver->forAccount($listing->marketplaceAccount, $month->endOfMonth());
            }

            $deviations[] = $this->calculate($listing, $parameters, $feesByAccount[$accountId]);
        }

        return collect($deviations);
    }

    /**
     * Deviation of the listing with the given parameters and account fee.
     */
    private function calculate(Listing $listing, ?PricingParameter $parameters, ?MarketplaceFee $fee): MarginDeviation
    {
        $currentPrice = $listing->current_price;

        try {
            $productCost = $this->costResolver->currentCost($listing->product);
        } catch (KitWithoutComponentsException) {
            return new MarginDeviation(
                listing: $listing,
                currentPrice: $currentPrice,
                cost: null,
                suggestedPrice: $this->suggestedPriceCalculator->forAccount('0', '0', $parameters, $fee),
                missingPrice: $currentPrice === null,
                missingCost: true,
            );
        }

        $packaging = $this->costResolver->packagingCost($listing->product);
        $suggestedPrice = $this->suggestedPriceCalculator->forAccount($productCost, $packaging, $parameters, $fee);
        $cost = Decimal::money(Decimal::add($productCost, $packaging));
        $missingPrice = $currentPrice === null || Decimal::compare($currentPrice, '0') <= 0;

        if ($missingPrice || $parameters === null || $fee === null) {
            return new MarginDeviation(
                listing: $listing,
                currentPrice: $currentPrice,
                cost: $cost,
                suggestedPrice: $suggestedPrice,
                targetMargin: $parameters?->target_margin_rate,
                missingPrice: $missingPrice,
            );
        }

        $realMargin = Decimal::sub('1', Decimal::add(
            Decimal::div($cost, $currentPrice),
            $parameters->fixed_expense_rate,
            MarkupCalculator::variableExpenseRate($parameters),
            $fee->commission_rate,
        ));

        return new MarginDeviation(
            listing: $listing,
            currentPrice: $currentPrice,
            cost: $cost,
            suggestedPrice: $suggestedPrice,
            realMargin: Decimal::percent($realMargin),
            targetMargin: $parameters->target_margin_rate,
            deviation: Decimal::percent(Decimal::sub($realMargin, $parameters->target_margin_rate)),
        );
    }
}
