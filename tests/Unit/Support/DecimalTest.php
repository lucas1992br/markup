<?php

use App\Support\Decimal;
use BcMath\Number;

test('rounds half-up to 2 decimal places for money', function () {
    expect(Decimal::round('10.005', 2))->toBe('10.01')
        ->and(Decimal::money('10.005'))->toBe('10.01')
        ->and(Decimal::money('10.004'))->toBe('10.00')
        ->and(Decimal::money('-10.005'))->toBe('-10.01')
        ->and(Decimal::money('2.675'))->toBe('2.68')
        ->and(Decimal::money('7'))->toBe('7.00')
        ->and(Decimal::money(15))->toBe('15.00');
});

test('rounds half-up to 4 decimal places for percentages', function () {
    expect(Decimal::round('0.12345', 4))->toBe('0.1235')
        ->and(Decimal::percent('0.12345'))->toBe('0.1235')
        ->and(Decimal::percent('0.15'))->toBe('0.1500');
});

test('rounding a tiny negative value to zero does not keep the sign', function () {
    expect(Decimal::money('-0.004'))->toBe('0.00');
});

test('sum of 0.1 and 0.2 is exactly 0.30', function () {
    $sum = Decimal::add('0.1', '0.2');

    expect($sum)->toBeInstanceOf(Number::class)
        ->and(Decimal::compare($sum, '0.3'))->toBe(0)
        ->and(Decimal::money($sum))->toBe('0.30');
});

test('adds multiple values', function () {
    expect(Decimal::money(Decimal::add('10.10', '20.20', '30.30', 1)))->toBe('61.60')
        ->and(Decimal::money(Decimal::add()))->toBe('0.00');
});

test('subtracts and multiplies exactly', function () {
    expect(Decimal::money(Decimal::sub('100.00', '33.33')))->toBe('66.67')
        ->and(Decimal::money(Decimal::mul('19.99', '3')))->toBe('59.97')
        ->and(Decimal::money(Decimal::mul('100.00', '0.1500')))->toBe('15.00');
});

test('divides with enough precision before rounding', function () {
    expect(Decimal::money(Decimal::div('100', '3')))->toBe('33.33')
        ->and(Decimal::percent(Decimal::div('1', '3')))->toBe('0.3333')
        ->and(Decimal::money(Decimal::div('2', '3')))->toBe('0.67');
});

test('division by zero throws instead of returning INF', function (string $divisor) {
    Decimal::div('10', $divisor);
})->with(['0', '0.00', '-0'])->throws(DivisionByZeroError::class);

test('accepts BcMath numbers as input', function () {
    expect(Decimal::money(Decimal::add(new Number('1.115'), '0')))->toBe('1.12');
});

test('detects zero and negative values', function () {
    expect(Decimal::isZero('0.00'))->toBeTrue()
        ->and(Decimal::isZero('0.01'))->toBeFalse()
        ->and(Decimal::isNegative('-0.01'))->toBeTrue()
        ->and(Decimal::isNegative('0'))->toBeFalse();
});
