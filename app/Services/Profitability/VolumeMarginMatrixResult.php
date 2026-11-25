<?php

namespace App\Services\Profitability;

use Illuminate\Support\Collection;

/**
 * Volume × margin matrix of a period with the cuts used, for display: `volumeCut` (median of the
 * units, may end in .5) and `marginCut` (fraction with 4 places, `null` without points).
 * `isMarginCutMedian` flags that no pricing parameters exist for the final competence, so the
 * median MC % was used instead of the target margin.
 */
final readonly class VolumeMarginMatrixResult
{
    /**
     * @param  Collection<int, MatrixPoint>  $points
     */
    public function __construct(
        public Collection $points,
        public ?string $volumeCut,
        public ?string $marginCut,
        public bool $isMarginCutMedian,
    ) {}

    /**
     * Points of each quadrant, in the order protect / review price / invest / evaluate.
     *
     * @return array<string, Collection<int, MatrixPoint>>
     */
    public function byQuadrant(): array
    {
        $groups = [];

        foreach (MatrixQuadrant::cases() as $quadrant) {
            $groups[$quadrant->value] = $this->points
                ->filter(fn (MatrixPoint $point): bool => $point->quadrant === $quadrant)
                ->values();
        }

        return $groups;
    }

    public function isEmpty(): bool
    {
        return $this->points->isEmpty();
    }
}
