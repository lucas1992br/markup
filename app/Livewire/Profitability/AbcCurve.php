<?php

namespace App\Livewire\Profitability;

use App\Livewire\Concerns\WithReportFilters;
use App\Services\Profitability\AbcCurve as AbcCurveService;
use App\Services\Profitability\AbcCurveResult;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * ABC curve (`profitability.abc`, permission `view-analytics`, US-5.4): SKUs of the selected
 * period and marketplace/account classified A/B/C by MC total, with share and accumulated share,
 * negative MC highlighted and a summary of how many SKUs fall in each class.
 *
 * Every calculation comes from {@see AbcCurveService}.
 *
 * @property-read AbcCurveResult $curve
 */
#[Title('Curva ABC')]
class AbcCurve extends Component
{
    use WithReportFilters;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('view-analytics');
    }

    /**
     * ABC curve of the selected period and accounts.
     */
    #[Computed]
    public function curve(): AbcCurveResult
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(AbcCurveService::class)->classify($from, $to, AccountFilter::accountIds($this->account));
    }

    public function render(): View
    {
        return view('livewire.profitability.abc-curve');
    }
}
