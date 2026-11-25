<?php

namespace App\Livewire\Profitability;

use App\Livewire\Concerns\WithReportFilters;
use App\Services\Profitability\MatrixPoint;
use App\Services\Profitability\VolumeMarginMatrix;
use App\Services\Profitability\VolumeMarginMatrixResult;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Volume × margin matrix (`profitability.matrix`, permission `view-analytics`, US-5.5): scatter
 * plot of units × weighted MC % of each SKU of the selected period and marketplace/account, with
 * the cut lines labelled with the values used, and the list of SKUs of each quadrant below it.
 *
 * The TallStackUI chart has no scatter type, so the plot is drawn as responsive HTML (dots
 * positioned in percentages). Classification and cuts come from {@see VolumeMarginMatrix}; this
 * component only maps them onto the plot area.
 *
 * @property-read VolumeMarginMatrixResult $matrix
 * @property-read array{points: list<array{sku: string, name: string, units: int, marginRate: string, quadrant: string, x: float, y: float}>, volumeCutX: float|null, marginCutY: float|null, maxUnits: int, minRate: float, maxRate: float} $plot
 */
#[Title('Matriz volume × margem')]
class Matrix extends Component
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
     * Matrix of the selected period and accounts.
     */
    #[Computed]
    public function matrix(): VolumeMarginMatrixResult
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        return app(VolumeMarginMatrix::class)->build($from, $to, AccountFilter::accountIds($this->account));
    }

    /**
     * Positions (0–100%) of each point and of the cut lines on the plot area. The horizontal
     * axis goes from 0 to the highest units; the vertical one spans the MC % of the points and
     * the margin cut, always including 0.
     *
     * @return array{points: list<array{sku: string, name: string, units: int, marginRate: string, quadrant: string, x: float, y: float}>, volumeCutX: float|null, marginCutY: float|null, maxUnits: int, minRate: float, maxRate: float}
     */
    #[Computed]
    public function plot(): array
    {
        $matrix = $this->matrix;
        $rates = $matrix->points->map(fn (MatrixPoint $point): float => (float) $point->line->marginRate)->all();

        if ($matrix->marginCut !== null) {
            $rates[] = (float) $matrix->marginCut;
        }

        $maxUnits = max(1, (int) $matrix->points->max(fn (MatrixPoint $point): int => $point->line->units));
        $minRate = min(0.0, ...($rates ?: [0.0]));
        $maxRate = max(0.0, ...($rates ?: [0.0]));

        if ($maxRate - $minRate < 0.0001) {
            $maxRate = $minRate + 0.01;
        }

        $toX = fn (float $units): float => round($units / $maxUnits * 100, 2);
        $toY = fn (float $rate): float => round(($rate - $minRate) / ($maxRate - $minRate) * 100, 2);

        return [
            'points' => array_values($matrix->points->map(fn (MatrixPoint $point): array => [
                'sku' => $point->line->sku,
                'name' => $point->line->name,
                'units' => $point->line->units,
                'marginRate' => (string) $point->line->marginRate,
                'quadrant' => $point->quadrant->value,
                'x' => $toX((float) $point->line->units),
                'y' => $toY((float) $point->line->marginRate),
            ])->all()),
            'volumeCutX' => $matrix->volumeCut === null ? null : $toX((float) $matrix->volumeCut),
            'marginCutY' => $matrix->marginCut === null ? null : $toY((float) $matrix->marginCut),
            'maxUnits' => $maxUnits,
            'minRate' => $minRate,
            'maxRate' => $maxRate,
        ];
    }

    public function render(): View
    {
        return view('livewire.profitability.matrix');
    }
}
