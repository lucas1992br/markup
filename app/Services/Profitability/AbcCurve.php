<?php

namespace App\Services\Profitability;

use App\Support\Decimal;
use BcMath\Number;
use Carbon\CarbonInterface;

/**
 * ABC curve by contribution margin (US-5.4, Key Concept "Curva ABC"): SKUs sorted by MC total
 * (never by gross amount), each with its share of the total and the accumulated share.
 *
 * - The base of the shares is the sum of the positive MC totals, so the accumulated share of the
 *   positive SKUs reaches exactly 100%.
 * - A SKU is A while the accumulated share before it is below the A limit, B while below the B
 *   limit, C otherwise — so the SKU that crosses a limit still belongs to the band it starts in.
 * - SKUs with zero or negative MC total are always C; negative ones are flagged.
 *
 * Limits come from `config('profitability.abc')` (defaults: A 80%, B 95%).
 */
class AbcCurve
{
    public function __construct(private readonly ProfitabilityReport $report) {}

    /**
     * Classify the SKUs sold in the period, restricted to the accounts (`null` = all).
     *
     * @param  list<int>|null  $accountIds
     */
    public function classify(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): AbcCurveResult
    {
        $bands = config('profitability.abc', ['a' => 0.80, 'b' => 0.95]);
        $classALimit = (float) ($bands['a'] ?? 0.80);
        $classBLimit = (float) ($bands['b'] ?? 0.95);

        $lines = $this->report->bySku($from, $to, $accountIds, 'contribution_margin_total', 'desc');

        $positiveTotal = Decimal::add('0', ...$lines
            ->map(fn (SkuProfitability $line): string => $line->contributionMarginTotal)
            ->filter(fn (string $margin): bool => Decimal::compare($margin, '0') > 0)
            ->values()
            ->all());

        $accumulated = new Number('0');

        $items = $lines->map(function (SkuProfitability $line) use ($positiveTotal, $classALimit, $classBLimit, &$accumulated): AbcCurveItem {
            $isPositive = Decimal::compare($line->contributionMarginTotal, '0') > 0;
            $share = Decimal::isZero($positiveTotal) ? new Number('0') : Decimal::div($line->contributionMarginTotal, $positiveTotal);
            $previousShare = $accumulated;

            if ($isPositive) {
                $accumulated = $accumulated->add($share);
            }

            return new AbcCurveItem(
                line: $line,
                class: $isPositive ? $this->classFor($previousShare, $classALimit, $classBLimit) : AbcClass::C,
                share: Decimal::percent($share),
                cumulativeShare: Decimal::percent($accumulated),
                isNegativeMargin: Decimal::isNegative($line->contributionMarginTotal),
            );
        })->values();

        return new AbcCurveResult(
            items: $items,
            contributionMarginTotal: Decimal::money($positiveTotal),
            classALimit: $classALimit,
            classBLimit: $classBLimit,
        );
    }

    /**
     * Class of a positive SKU from the accumulated share of the SKUs before it.
     */
    private function classFor(Number $previousShare, float $classALimit, float $classBLimit): AbcClass
    {
        if (Decimal::compare($previousShare, $this->limit($classALimit)) < 0) {
            return AbcClass::A;
        }

        if (Decimal::compare($previousShare, $this->limit($classBLimit)) < 0) {
            return AbcClass::B;
        }

        return AbcClass::C;
    }

    /**
     * Band limit as an exact decimal string.
     */
    private function limit(float $limit): string
    {
        return number_format($limit, 4, '.', '');
    }
}
