<?php

namespace App\Support\Filters;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Defaults and parsing for the competence (month/year) and period (date range) filters.
 *
 * Competence values use the `Y-m` format emitted by `x-date month-year-only`; periods are
 * the `[Y-m-d, Y-m-d]` pair emitted by `x-date range`.
 */
class PeriodFilter
{
    /**
     * The current month as a competence value (`Y-m`).
     */
    public static function currentCompetence(): string
    {
        return Date::now()->format('Y-m');
    }

    /**
     * The current month as a period: first and last day.
     *
     * @return array{0: string, 1: string}
     */
    public static function currentMonth(): array
    {
        $now = Date::now();

        return [$now->startOfMonth()->toDateString(), $now->endOfMonth()->toDateString()];
    }

    /**
     * First day of the selected competence; invalid values fall back to the current month.
     */
    public static function competenceMonth(?string $competence): CarbonImmutable
    {
        $month = is_string($competence) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competence) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $competence)
            : null;

        return ($month ?: CarbonImmutable::now())->startOfMonth();
    }

    /**
     * Inclusive bounds of the selected period (start of the first day, end of the last day).
     *
     * An incomplete or invalid range falls back to the current month; reversed dates are swapped.
     *
     * @param  array<int, string|null>|null  $period
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function bounds(?array $period): array
    {
        try {
            $start = filled($period[0] ?? null) ? CarbonImmutable::parse($period[0]) : null;
            $end = filled($period[1] ?? null) ? CarbonImmutable::parse($period[1]) : null;
        } catch (Throwable) {
            $start = $end = null;
        }

        if ($start === null || $end === null) {
            [$start, $end] = array_map(fn (string $date): CarbonImmutable => CarbonImmutable::parse($date), self::currentMonth());
        }

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        return [$start->startOfDay(), $end->endOfDay()];
    }
}
