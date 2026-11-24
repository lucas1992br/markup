<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Date;

/**
 * Keeps `competence_month` on the first day of its month and filters records by competence.
 */
trait HasCompetenceMonth
{
    /**
     * Normalize any date assigned to `competence_month` to the first day of that month.
     *
     * @return Attribute<never, string|null>
     */
    protected function competenceMonth(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => $value === null
                ? null
                : Date::parse($value)->startOfMonth()->toDateString(),
        );
    }

    /**
     * Restrict the query to the competence (month) containing the given date.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forCompetence(Builder $query, CarbonInterface $month): void
    {
        $query->whereDate('competence_month', $month->copy()->startOfMonth()->toDateString());
    }
}
