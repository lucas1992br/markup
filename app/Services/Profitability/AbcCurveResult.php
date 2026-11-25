<?php

namespace App\Services\Profitability;

use Illuminate\Support\Collection;

/**
 * ABC curve of a period: items sorted by MC total (highest first), the MC total used as the base
 * of the shares and the band limits used.
 */
final readonly class AbcCurveResult
{
    /**
     * @param  Collection<int, AbcCurveItem>  $items
     */
    public function __construct(
        public Collection $items,
        public string $contributionMarginTotal,
        public float $classALimit,
        public float $classBLimit,
    ) {}

    /**
     * Number of SKUs in each class.
     *
     * @return array<string, int>
     */
    public function classCounts(): array
    {
        $counts = [];

        foreach (AbcClass::cases() as $class) {
            $counts[$class->value] = $this->items->filter(fn (AbcCurveItem $item): bool => $item->class === $class)->count();
        }

        return $counts;
    }

    public function isEmpty(): bool
    {
        return $this->items->isEmpty();
    }
}
