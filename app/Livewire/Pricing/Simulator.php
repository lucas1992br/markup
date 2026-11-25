<?php

namespace App\Livewire\Pricing;

use App\Models\MarketplaceAccount;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Costs\ProductCostResolver;
use App\Services\Pricing\InfeasiblePricingException;
use App\Services\Pricing\MarketplaceFeeResolver;
use App\Services\Pricing\Markup;
use App\Services\Pricing\MarkupCalculator;
use App\Services\Pricing\SuggestedPrice;
use App\Services\Pricing\SuggestedPriceCalculator;
use App\Support\Decimal;
use App\Support\Filters\PeriodFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Price simulator (`pricing.simulator`, permission `use-pricing`, US-7.1): pick a product (its
 * current cost and packaging fill the inputs) or type a free cost, choose the competence (current
 * month by default) and see the markup divisor, multiplier and base price, plus the suggested
 * price in every active store account — or why it cannot be calculated ("combinação inviável",
 * "conta sem taxa cadastrada", "competência sem parâmetros").
 *
 * Every input is bound live, so the results are recalculated as soon as they change. The
 * calculations live in {@see MarkupCalculator} and {@see SuggestedPriceCalculator}.
 *
 * @property-read PricingParameter|null $parameters
 * @property-read string|null $costValue
 * @property-read string $packagingValue
 * @property-read Markup|null $markup
 * @property-read bool $isMarkupInfeasible
 * @property-read list<array{account: MarketplaceAccount, commissionRate: string|null, fixedFee: string|null, averageShipping: string|null, suggestedPrice: SuggestedPrice}> $accountPrices
 */
#[Title('Simulador de preço')]
class Simulator extends Component
{
    /** Selected competence (`Y-m`). */
    #[Url]
    public string $competence = '';

    /** Selected product (id); null means a free cost. */
    #[Url]
    public ?int $product = null;

    /** Unit cost as typed (accepts "30,50" or "30.50"). */
    public string $cost = '';

    /** Packaging cost as typed. */
    public string $packaging = '';

    /** Message shown when the selected kit has no components to derive its cost. */
    public ?string $costWarning = null;

    /**
     * Authorize the page on the server and default the competence to the current month.
     */
    public function mount(): void
    {
        $this->authorize('use-pricing');

        $this->competence = $this->competenceMonth()->format('Y-m');
        $this->fillFromProduct();
    }

    /**
     * Normalize the selected competence.
     */
    public function updatedCompetence(): void
    {
        $this->competence = $this->competenceMonth()->format('Y-m');
    }

    /**
     * Load the current cost and packaging of the newly selected product.
     */
    public function updatedProduct(): void
    {
        if ($this->product !== null && ! Product::query()->whereKey($this->product)->exists()) {
            $this->product = null;
        }

        $this->fillFromProduct();
    }

    /**
     * Typing a cost turns the simulation into a free cost one.
     */
    public function updatedCost(): void
    {
        $this->product = null;
        $this->costWarning = null;
    }

    /**
     * First day of the selected competence.
     */
    public function competenceMonth(): CarbonImmutable
    {
        return PeriodFilter::competenceMonth($this->competence);
    }

    /**
     * Pricing parameters of the selected competence, if registered.
     */
    #[Computed]
    public function parameters(): ?PricingParameter
    {
        return PricingParameter::findForCompetence($this->competenceMonth());
    }

    /**
     * Typed cost as a money string, or null when blank or invalid.
     */
    #[Computed]
    public function costValue(): ?string
    {
        return $this->toMoney($this->cost);
    }

    /**
     * Typed packaging as a money string (blank or invalid count as zero).
     */
    #[Computed]
    public function packagingValue(): string
    {
        return $this->toMoney($this->packaging) ?? '0.00';
    }

    /**
     * Markup of the cost, or null without cost, without parameters or when infeasible.
     */
    #[Computed]
    public function markup(): ?Markup
    {
        if ($this->costValue === null || $this->parameters === null) {
            return null;
        }

        try {
            return app(MarkupCalculator::class)->calculate($this->costValue, $this->parameters);
        } catch (InfeasiblePricingException) {
            return null;
        }
    }

    /**
     * Whether the parameters of the competence leave no room for a markup (DF% + DV% + ML% ≥ 100%).
     */
    #[Computed]
    public function isMarkupInfeasible(): bool
    {
        return $this->costValue !== null && $this->parameters !== null && $this->markup === null;
    }

    /**
     * Suggested price in each active account, with the fees in force at the end of the competence.
     *
     * @return list<array{account: MarketplaceAccount, commissionRate: string|null, fixedFee: string|null, averageShipping: string|null, suggestedPrice: SuggestedPrice}>
     */
    #[Computed]
    public function accountPrices(): array
    {
        if ($this->costValue === null) {
            return [];
        }

        $feeDate = $this->competenceMonth()->endOfMonth();
        $feeResolver = app(MarketplaceFeeResolver::class);
        $calculator = app(SuggestedPriceCalculator::class);
        $rows = [];

        $accounts = MarketplaceAccount::query()->active()->with('marketplace')->get();

        foreach ($accounts->sortBy(fn (MarketplaceAccount $account): string => $account->marketplace->name.'|'.$account->store_name) as $account) {
            $fee = $feeResolver->forAccount($account, $feeDate);

            $rows[] = [
                'account' => $account,
                'commissionRate' => $fee?->commission_rate,
                'fixedFee' => $fee?->fixed_fee,
                'averageShipping' => $fee?->average_shipping,
                'suggestedPrice' => $calculator->forAccount($this->costValue, $this->packagingValue, $this->parameters, $fee),
            ];
        }

        return $rows;
    }

    /**
     * Products offered by the selector ("SKU — Nome"), active ones only.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function productOptions(): array
    {
        return array_values(Product::query()
            ->active()
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->map(fn (Product $product): array => ['label' => "{$product->sku} — {$product->name}", 'value' => $product->id])
            ->all());
    }

    /**
     * Fill cost and packaging with the current values of the selected product.
     */
    private function fillFromProduct(): void
    {
        $this->costWarning = null;

        if ($this->product === null) {
            return;
        }

        $product = Product::query()->with('components')->find($this->product);

        if ($product === null) {
            $this->product = null;

            return;
        }

        $resolver = app(ProductCostResolver::class);

        try {
            $this->cost = $resolver->currentCost($product);
        } catch (KitWithoutComponentsException $exception) {
            $this->cost = '';
            $this->costWarning = $exception->getMessage();
        }

        $this->packaging = $resolver->packagingCost($product);
    }

    /**
     * Typed amount → money string; blank, invalid or negative values become null.
     */
    private function toMoney(string $value): ?string
    {
        $value = str_replace([' ', 'R$'], '', trim($value));

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return Decimal::money($value);
    }

    public function render(): View
    {
        return view('livewire.pricing.simulator');
    }
}
