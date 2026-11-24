<?php

namespace Database\Factories\Concerns;

use App\Support\Decimal;

/**
 * Random money and rate values built from integers, so factories never go through float.
 */
trait GeneratesDecimals
{
    /**
     * A random monetary value between the given amounts in cents, e.g. money(1000, 5000) → "10.00".."50.00".
     */
    protected function money(int $minCents, int $maxCents): string
    {
        return Decimal::money(Decimal::div(fake()->numberBetween($minCents, $maxCents), 100));
    }

    /**
     * A random rate fraction between the given basis points (1/10000), e.g. rate(1000, 2000) → "0.1000".."0.2000".
     */
    protected function rate(int $minBasisPoints, int $maxBasisPoints): string
    {
        return Decimal::percent(Decimal::div(fake()->numberBetween($minBasisPoints, $maxBasisPoints), 10000));
    }
}
