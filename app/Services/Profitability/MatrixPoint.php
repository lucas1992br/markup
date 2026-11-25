<?php

namespace App\Services\Profitability;

/**
 * One SKU in the volume × margin matrix: its profitability line (units and weighted MC %) and
 * the quadrant it falls in.
 */
final readonly class MatrixPoint
{
    public function __construct(
        public SkuProfitability $line,
        public MatrixQuadrant $quadrant,
    ) {}
}
