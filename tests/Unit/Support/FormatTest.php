<?php

use App\Support\Format;
use BcMath\Number;
use Carbon\CarbonImmutable;

test('formats money in pt_BR', function (mixed $value, string $expected) {
    expect(Format::money($value))->toBe($expected);
})->with([
    'float' => [1234.5, 'R$ 1.234,50'],
    'string' => ['1234.56', 'R$ 1.234,56'],
    'negative int' => [-10, '-R$ 10,00'],
    'millions' => ['1234567.891', 'R$ 1.234.567,89'],
    'zero' => ['0', 'R$ 0,00'],
    'half-up' => ['10.005', 'R$ 10,01'],
    'bcmath number' => [new Number('99.9'), 'R$ 99,90'],
    'hundreds' => ['999.99', 'R$ 999,99'],
]);

test('formats percentage fractions in pt_BR', function (mixed $value, string $expected) {
    expect(Format::percent($value))->toBe($expected);
})->with([
    'fraction' => ['0.1500', '15,00%'],
    'rounded' => ['0.12345', '12,35%'],
    'negative' => ['-0.0525', '-5,25%'],
    'above 100%' => ['12.5', '1.250,00%'],
]);

test('null and blank values are shown as dash', function () {
    expect(Format::money(null))->toBe('—')
        ->and(Format::percent(null))->toBe('—')
        ->and(Format::money(''))->toBe('—')
        ->and(Format::competence(null))->toBe('—');
});

test('formats competence as month/year', function (mixed $value) {
    expect(Format::competence($value))->toBe('11/2026');
})->with([
    'year-month string' => ['2026-11'],
    'date string' => ['2026-11-24'],
    'date object' => [CarbonImmutable::create(2026, 11, 30)],
]);

test('detects negative values at displayed precision', function () {
    expect(Format::isNegative(-10))->toBeTrue()
        ->and(Format::isNegative('10'))->toBeFalse()
        ->and(Format::isNegative('-0.001'))->toBeFalse()
        ->and(Format::isNegative(null))->toBeFalse();
});
