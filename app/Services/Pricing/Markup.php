<?php

namespace App\Services\Pricing;

/**
 * Markup of a cost: divisor and multiplier are fractions with 4 decimal places and the base
 * price is a money value with 2 decimal places.
 */
final readonly class Markup
{
    public function __construct(
        public string $divisor,
        public string $multiplier,
        public string $basePrice,
    ) {}
}
