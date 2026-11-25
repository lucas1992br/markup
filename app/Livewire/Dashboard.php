<?php

namespace App\Livewire;

use App\Services\Profitability\DashboardMetrics;
use App\Services\Profitability\DashboardSummary;
use App\Services\Profitability\MarketplaceProfitability;
use App\Support\Filters\PeriodFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Dashboard (`dashboard`, permission `view-dashboard`, US-5.3): `x-stats` cards with the gross
 * amount, net amount and MC total of the selected month (current month by default), a chart of
 * the MC % by marketplace, the top 10 SKUs by MC total and the 10 worst MC %, plus cards linking
 * to the margin deviation (products below the target margin) and to the unlinked SKUs.
 *
 * Every indicator comes from {@see DashboardMetrics}.
 *
 * @property-read DashboardSummary $summary
 */
#[Title('Dashboard')]
class Dashboard extends Component
{
    /** Selected month (`Y-m`). */
    #[Url]
    public string $competence = '';

    /**
     * Authorize the page on the server and default the month to the current one.
     */
    public function mount(): void
    {
        $this->authorize('view-dashboard');

        $this->competence = $this->month()->format('Y-m');
    }

    /**
     * Normalize an invalid month back to the current one.
     */
    public function updatedCompetence(): void
    {
        $this->competence = $this->month()->format('Y-m');
    }

    /**
     * First day of the selected month.
     */
    public function month(): CarbonImmutable
    {
        return PeriodFilter::competenceMonth($this->competence);
    }

    /**
     * Indicators of the selected month.
     */
    #[Computed]
    public function summary(): DashboardSummary
    {
        return app(DashboardMetrics::class)->forMonth($this->month());
    }

    /**
     * Chart data of the MC % by marketplace: labels and values in percentage points.
     *
     * @return array{labels: list<string>, series: list<float>}
     */
    #[Computed]
    public function marginRateChart(): array
    {
        $lines = $this->summary->marginRateByMarketplace
            ->filter(fn (MarketplaceProfitability $line): bool => $line->marginRate !== null)
            ->values();

        return [
            'labels' => array_values($lines->map(fn (MarketplaceProfitability $line): string => $line->marketplaceName)->all()),
            'series' => array_values($lines->map(fn (MarketplaceProfitability $line): float => round((float) $line->marginRate * 100, 2))->all()),
        ];
    }

    public function render(): View
    {
        return view('livewire.dashboard');
    }
}
