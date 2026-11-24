<?php

namespace App\Support;

use BcMath\Number;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * pt_BR display formatting for money, percentages and competence (month/year).
 *
 * Values are converted to decimal strings and rounded through App\Support\Decimal,
 * so no float arithmetic is involved in formatting.
 */
final class Format
{
    /**
     * Placeholder shown when there is no value.
     */
    public const string EMPTY = '—';

    /**
     * Format a monetary value as Brazilian Real: 1234.5 → "R$ 1.234,50", -10 → "-R$ 10,00".
     */
    public static function money(Number|string|int|float|null $value): string
    {
        if (self::isBlank($value)) {
            return self::EMPTY;
        }

        $rounded = Decimal::money(self::toDecimal($value));

        return self::sign($rounded).'R$ '.self::localize($rounded);
    }

    /**
     * Format a percentage stored as a fraction: 0.1500 → "15,00%".
     */
    public static function percent(Number|string|int|float|null $value): string
    {
        if (self::isBlank($value)) {
            return self::EMPTY;
        }

        $rounded = Decimal::money(Decimal::mul(self::toDecimal($value), '100'));

        return self::sign($rounded).self::localize($rounded).'%';
    }

    /**
     * Format a competence (reference month): 2026-11 / 2026-11-24 / date → "11/2026".
     */
    public static function competence(DateTimeInterface|string|null $value): string
    {
        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return self::EMPTY;
            }

            $value = preg_match('/^\d{4}-\d{2}$/', $value) === 1
                ? CarbonImmutable::createFromFormat('!Y-m', $value)
                : CarbonImmutable::parse($value);
        }

        if ($value === null) {
            return self::EMPTY;
        }

        return $value->format('m/Y');
    }

    /**
     * Determine whether the value is negative once rounded to the displayed precision
     * (2 places for money, 4 places for percentage fractions).
     */
    public static function isNegative(Number|string|int|float|null $value, int $places = Decimal::MONEY_SCALE): bool
    {
        if (self::isBlank($value)) {
            return false;
        }

        return Decimal::isNegative(Decimal::round(self::toDecimal($value), $places));
    }

    private static function isBlank(Number|string|int|float|null $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * Convert the display input into an exact decimal representation.
     */
    private static function toDecimal(Number|string|int|float $value): Number|string|int
    {
        if (is_float($value)) {
            return self::floatToDecimalString($value);
        }

        return $value;
    }

    /**
     * Convert a float into its shortest exact decimal string (no scientific notation).
     */
    private static function floatToDecimalString(float $value): string
    {
        $representation = var_export($value, true);

        if (! str_contains(strtolower($representation), 'e')) {
            return $representation;
        }

        return rtrim(rtrim(sprintf('%.14F', $value), '0'), '.');
    }

    private static function sign(string $rounded): string
    {
        return str_starts_with($rounded, '-') ? '-' : '';
    }

    /**
     * Convert an absolute "1234.50" decimal string into pt_BR notation "1.234,50".
     */
    private static function localize(string $rounded): string
    {
        [$integer, $fraction] = explode('.', ltrim($rounded, '-'));

        $integer = strrev(implode('.', str_split(strrev($integer), 3)));

        return $integer.','.$fraction;
    }
}
