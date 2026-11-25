<?php

namespace App\Livewire\Profitability;

use App\Livewire\Concerns\WithReportFilters;
use App\Livewire\Concerns\WithTableControls;
use App\Services\Profitability\AccountProfitability;
use App\Services\Profitability\PendingProfitability;
use App\Services\Profitability\ProfitabilityReport;
use App\Services\Profitability\SkuProfitability;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Profitability by SKU (`profitability.by-sku`, permission `view-margins`, US-5.2): one row per SKU
 * of the selected period and marketplace/account with units, gross amount, MC total, MC per unit
 * and MC % (weighted), each expandable into the marketplace breakdown, sortable by any column.
 *
 * Unlinked items stay out of the rows; a warning shows their pending gross amount with a link to
 * the linking screen. The account totals (gross/net of the imported orders) come below the table.
 * Every aggregation comes from {@see ProfitabilityReport}.
 *
 * @property-read Collection<int, SkuProfitability> $rows
 * @property-read Collection<int, Collection<int, SkuProfitability>> $marketplaceBreakdown
 * @property-read Collection<int, AccountProfitability> $accountTotals
 * @property-read PendingProfitability $pending
 */
#[Title('Rentabilidade por SKU')]
class BySku extends Component
{
    use WithReportFilters, WithTableControls;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('view-margins');
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['contribution_margin_total', 'sku', 'units', 'gross_amount', 'net_amount', 'margin_per_unit', 'margin_rate'];
    }

    /**
     * Highest MC total first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'contribution_margin_total', 'direction' => 'desc'];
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
            ['index' => 'sku', 'label' => 'SKU'],
            ['index' => 'units', 'label' => 'Unidades'],
            ['index' => 'gross_amount', 'label' => 'Faturamento bruto'],
            ['index' => 'net_amount', 'label' => 'Valor líquido'],
            ['index' => 'margin_per_unit', 'label' => 'MC unitária'],
            ['index' => 'margin_rate', 'label' => 'MC %'],
            ['index' => 'contribution_margin_total', 'label' => 'MC total'],
        ];
    }

    /**
     * SKU rows of the period, sorted by the selected column.
     *
     * @return Collection<int, SkuProfitability>
     */
    #[Computed]
    public function rows(): Collection
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(ProfitabilityReport::class)->bySku(
            $from,
            $to,
            AccountFilter::accountIds($this->account),
            $this->sort['column'],
            $this->sort['direction'],
        );
    }

    /**
     * Marketplace lines of each SKU, keyed by product id.
     *
     * @return Collection<int, Collection<int, SkuProfitability>>
     */
    #[Computed]
    public function marketplaceBreakdown(): Collection
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(ProfitabilityReport::class)
            ->bySkuAndMarketplace($from, $to, AccountFilter::accountIds($this->account))
            ->groupBy(fn (SkuProfitability $line): int => $line->productId);
    }

    /**
     * Totals of each account in the period.
     *
     * @return Collection<int, AccountProfitability>
     */
    #[Computed]
    public function accountTotals(): Collection
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(ProfitabilityReport::class)->accountTotals($from, $to, AccountFilter::accountIds($this->account));
    }

    /**
     * Unlinked items and items awaiting parameters of the period.
     */
    #[Computed]
    public function pending(): PendingProfitability
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(ProfitabilityReport::class)->pending($from, $to, AccountFilter::accountIds($this->account));
    }

    public function render(): View
    {
        return view('livewire.profitability.by-sku');
    }
}
