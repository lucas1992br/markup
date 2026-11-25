<?php

namespace App\Livewire\Pricing;

use App\Livewire\Concerns\WithTableControls;
use App\Models\Listing;
use App\Services\Pricing\MarginDeviation as ListingMarginDeviation;
use App\Services\Pricing\MarginDeviationCalculator;
use App\Support\Decimal;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Margin deviation (`pricing.deviation`, permission `use-pricing`, US-7.2): every listing with a
 * current price — product, account, current price, suggested price, real margin, target margin
 * and deviation — for the selected competence (current month by default). Negative deviations
 * are highlighted; listings whose account has no fee or whose competence has no parameters show
 * a warning on the row instead of the values.
 *
 * Filters: "somente abaixo da meta", marketplace/account and a search by product SKU/name; the
 * table is sortable by deviation (worst first by default), real margin and prices. Since these
 * values are calculated ({@see MarginDeviationCalculator}), filtering by target, sorting and
 * pagination happen over the calculated collection; rows without values always come last.
 *
 * @property-read LengthAwarePaginator<int, ListingMarginDeviation> $rows
 */
#[Title('Desvio de margem')]
class MarginDeviation extends Component
{
    use WithTableControls;

    /** Selected competence (`Y-m`). */
    #[Url]
    public string $competence = '';

    /** Selected marketplace/account (see AccountFilter). */
    #[Url]
    public string $account = AccountFilter::ALL;

    /** Whether only listings below the target margin are listed. */
    #[Url]
    public bool $onlyBelowTarget = false;

    /**
     * Value of each sortable column, read from the calculated deviation.
     *
     * @var array<string, string>
     */
    private const array SORT_VALUES = [
        'deviation' => 'deviation',
        'real_margin' => 'realMargin',
        'current_price' => 'currentPrice',
        'suggested_price' => 'suggestedPrice.price',
    ];

    /**
     * Authorize the page on the server and default the competence to the current month.
     */
    public function mount(): void
    {
        $this->authorize('use-pricing');

        $this->competence = $this->competenceMonth()->format('Y-m');
    }

    /**
     * Normalize the competence and go back to the first page whenever a filter changes.
     */
    public function updated(string $property): void
    {
        if ($property === 'competence') {
            $this->competence = $this->competenceMonth()->format('Y-m');
        }

        if (in_array($property, ['competence', 'account', 'onlyBelowTarget'], true)) {
            $this->resetPage();
        }
    }

    /**
     * First day of the selected competence.
     */
    public function competenceMonth(): CarbonImmutable
    {
        return PeriodFilter::competenceMonth($this->competence);
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return array_keys(self::SORT_VALUES);
    }

    /**
     * Worst deviations first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'deviation', 'direction' => 'asc'];
    }

    /**
     * Table headers.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'product', 'label' => 'Produto', 'sortable' => false],
            ['index' => 'account', 'label' => 'Conta', 'sortable' => false],
            ['index' => 'current_price', 'label' => 'Preço atual'],
            ['index' => 'suggested_price', 'label' => 'Preço sugerido'],
            ['index' => 'real_margin', 'label' => 'Margem real'],
            ['index' => 'target_margin', 'label' => 'Margem desejada', 'sortable' => false],
            ['index' => 'deviation', 'label' => 'Desvio'],
        ];
    }

    /**
     * Deviations of the current page.
     *
     * @return LengthAwarePaginator<int, ListingMarginDeviation>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $deviations = $this->sorted($this->deviations());
        $page = max(1, $this->getPage());

        return new LengthAwarePaginator(
            $deviations->forPage($page, $this->quantity)->values(),
            $deviations->count(),
            $this->quantity,
            $page,
            ['path' => route('pricing.deviation'), 'pageName' => 'page'],
        );
    }

    /**
     * Calculated deviations of the listings with a current price matching the filters.
     *
     * @return Collection<int, ListingMarginDeviation>
     */
    private function deviations(): Collection
    {
        $query = Listing::query()
            ->whereNotNull('current_price')
            ->with(['product.components', 'marketplaceAccount.marketplace']);

        AccountFilter::apply($query, $this->account);

        if (trim((string) $this->search) !== '') {
            $query->whereHas('product', fn (Builder $query) => $this->applySearch($query, ['sku', 'name']));
        }

        $deviations = app(MarginDeviationCalculator::class)->forListings($query->get(), $this->competenceMonth());

        if ($this->onlyBelowTarget) {
            $deviations = $deviations->filter(fn (ListingMarginDeviation $deviation): bool => $deviation->isBelowTarget());
        }

        return $deviations->values();
    }

    /**
     * Sort by the selected column; rows without that value always come last.
     *
     * @param  Collection<int, ListingMarginDeviation>  $deviations
     * @return Collection<int, ListingMarginDeviation>
     */
    private function sorted(Collection $deviations): Collection
    {
        $column = in_array($this->sort['column'], $this->sortableColumns(), true) ? $this->sort['column'] : $this->defaultSort()['column'];
        $path = self::SORT_VALUES[$column];
        $direction = $this->sort['direction'] === 'desc' ? -1 : 1;

        return $deviations->sort(function (ListingMarginDeviation $left, ListingMarginDeviation $right) use ($path, $direction): int {
            $leftValue = data_get($left, $path);
            $rightValue = data_get($right, $path);

            if ($leftValue === null || $rightValue === null) {
                return ($leftValue === null) <=> ($rightValue === null) ?: $left->listing->id <=> $right->listing->id;
            }

            return $direction * Decimal::compare($leftValue, $rightValue) ?: $left->listing->id <=> $right->listing->id;
        })->values();
    }

    public function render(): View
    {
        return view('livewire.pricing.margin-deviation');
    }
}
