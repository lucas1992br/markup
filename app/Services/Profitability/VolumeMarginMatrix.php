<?php

namespace App\Services\Profitability;

use App\Models\PricingParameter;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Volume × margin matrix (US-5.5, Key Concept "Matriz volume × margem"): each SKU of the period is
 * placed by units sold × weighted MC % into protect / review price / invest / evaluate.
 *
 * - Volume cut: median of the units of the SKUs.
 * - Margin cut: `target_margin_rate` of the competence of the period end (provisional — Open
 *   Question); without parameters for that competence, the median MC % is used and flagged.
 * - A SKU exactly on a cut belongs to the "high" side.
 * - SKUs without a MC % (no gross amount, e.g. only canceled orders) are left out.
 */
class VolumeMarginMatrix
{
    public function __construct(private readonly ProfitabilityReport $report) {}

    /**
     * Build the matrix of the period, restricted to the accounts (`null` = all).
     *
     * @param  list<int>|null  $accountIds
     */
    public function build(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): VolumeMarginMatrixResult
    {
        $lines = $this->report->bySku($from, $to, $accountIds, 'contribution_margin_total', 'desc')
            ->filter(fn (SkuProfitability $line): bool => $line->marginRate !== null)
            ->values();

        $parameters = PricingParameter::findForCompetence($to);
        $isMarginCutMedian = $parameters === null;

        if ($lines->isEmpty()) {
            return new VolumeMarginMatrixResult(
                points: collect(),
                volumeCut: null,
                marginCut: $parameters?->target_margin_rate,
                isMarginCutMedian: $isMarginCutMedian,
            );
        }

        $volumeCut = $this->median($lines->map(fn (SkuProfitability $line): string => (string) $line->units));
        $marginCut = $parameters !== null
            ? Decimal::percent($parameters->target_margin_rate)
            : Decimal::percent($this->median($lines->map(fn (SkuProfitability $line): string => (string) $line->marginRate)));

        $points = $lines->map(fn (SkuProfitability $line): MatrixPoint => new MatrixPoint(
            line: $line,
            quadrant: MatrixQuadrant::for(
                isHighVolume: Decimal::compare((string) $line->units, $volumeCut) >= 0,
                isHighMargin: Decimal::compare((string) $line->marginRate, $marginCut) >= 0,
            ),
        ))->values();

        return new VolumeMarginMatrixResult(
            points: $points,
            volumeCut: $this->trimZeros($volumeCut),
            marginCut: $marginCut,
            isMarginCutMedian: $isMarginCutMedian,
        );
    }

    /**
     * Median of the values: the middle one, or the average of the two middle ones.
     *
     * @param  Collection<int, string>  $values
     */
    private function median(Collection $values): string
    {
        $sorted = $values->sort(fn (string $left, string $right): int => Decimal::compare($left, $right))->values();
        $middle = intdiv($sorted->count(), 2);

        if ($sorted->count() % 2 === 1) {
            return (string) Decimal::of($sorted[$middle]);
        }

        return (string) Decimal::div(Decimal::add($sorted[$middle - 1], $sorted[$middle]), 2, 4);
    }

    /**
     * Drop the trailing zeros of a decimal string ("5.5000" → "5.5", "4.0000" → "4").
     */
    private function trimZeros(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
