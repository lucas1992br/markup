<?php

namespace App\Support;

use BcMath\Number;
use DivisionByZeroError;
use RoundingMode;
use ValueError;

/**
 * Arbitrary-precision decimal arithmetic built on top of BcMath\Number.
 *
 * Monetary and percentage values must never be handled as float. Every
 * operation accepts numeric strings, integers or BcMath\Number instances and
 * returns a BcMath\Number (operations) or a fixed-scale string (rounding).
 */
final class Decimal
{
    /**
     * Decimal places used for monetary values (numeric(14,2)).
     */
    public const int MONEY_SCALE = 2;

    /**
     * Decimal places used for percentages stored as fractions (numeric(7,4), 0.1500 = 15%).
     */
    public const int PERCENT_SCALE = 4;

    /**
     * Decimal places kept on intermediate division results before rounding.
     */
    public const int DIVISION_SCALE = 10;

    /**
     * Convert the given value into a BcMath\Number.
     *
     * @throws ValueError when the string is not numeric.
     */
    public static function of(Number|string|int $value): Number
    {
        if ($value instanceof Number) {
            return $value;
        }

        if (is_int($value)) {
            return new Number($value);
        }

        $value = trim($value);

        if (! is_numeric($value)) {
            throw new ValueError("Decimal value must be numeric, \"{$value}\" given.");
        }

        return new Number($value);
    }

    /**
     * Sum all the given values.
     */
    public static function add(Number|string|int ...$values): Number
    {
        $total = new Number('0');

        foreach ($values as $value) {
            $total = $total->add(self::of($value));
        }

        return $total;
    }

    /**
     * Subtract the subtrahend from the minuend.
     */
    public static function sub(Number|string|int $minuend, Number|string|int $subtrahend): Number
    {
        return self::of($minuend)->sub(self::of($subtrahend));
    }

    /**
     * Multiply the given values.
     */
    public static function mul(Number|string|int $multiplicand, Number|string|int $multiplier): Number
    {
        return self::of($multiplicand)->mul(self::of($multiplier));
    }

    /**
     * Divide the dividend by the divisor.
     *
     * @throws DivisionByZeroError when the divisor is zero.
     */
    public static function div(Number|string|int $dividend, Number|string|int $divisor, int $scale = self::DIVISION_SCALE): Number
    {
        $divisor = self::of($divisor);

        if (self::isZero($divisor)) {
            throw new DivisionByZeroError('Divisão por zero.');
        }

        return self::of($dividend)->div($divisor, $scale);
    }

    /**
     * Round half-up (away from zero) to the given number of decimal places,
     * always returning a string with exactly that many decimal places.
     */
    public static function round(Number|string|int $value, int $places): string
    {
        $rounded = self::of($value)->round($places, RoundingMode::HalfAwayFromZero);

        if (self::isZero($rounded)) {
            $rounded = new Number('0');
        }

        return (string) $rounded->add(new Number('0'), $places);
    }

    /**
     * Round a monetary value to 2 decimal places (half-up).
     */
    public static function money(Number|string|int $value): string
    {
        return self::round($value, self::MONEY_SCALE);
    }

    /**
     * Round a percentage fraction to 4 decimal places (half-up).
     */
    public static function percent(Number|string|int $value): string
    {
        return self::round($value, self::PERCENT_SCALE);
    }

    /**
     * Compare two values: -1 when $left < $right, 0 when equal, 1 when greater.
     */
    public static function compare(Number|string|int $left, Number|string|int $right): int
    {
        return self::of($left)->compare(self::of($right));
    }

    /**
     * Determine whether the value equals zero.
     */
    public static function isZero(Number|string|int $value): bool
    {
        return self::compare($value, '0') === 0;
    }

    /**
     * Determine whether the value is lower than zero.
     */
    public static function isNegative(Number|string|int $value): bool
    {
        return self::compare($value, '0') < 0;
    }
}
