@props(['value' => null])

<span {{ $attributes->class(['whitespace-nowrap tabular-nums', 'text-red-600 dark:text-red-400' => \App\Support\Format::isNegative($value, \App\Support\Decimal::PERCENT_SCALE)]) }}>{{ \App\Support\Format::percent($value) }}</span>
