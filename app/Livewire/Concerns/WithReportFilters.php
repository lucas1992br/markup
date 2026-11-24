<?php

namespace App\Livewire\Concerns;

use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;

/**
 * Filter state shared by report screens, bound with `wire:model.live` to
 * `<x-filters.competence>`, `<x-filters.period>` and `<x-filters.marketplace-account>`.
 *
 * Competence and period start at the current month; the account filter starts at "Todas".
 */
trait WithReportFilters
{
    /** Selected competence (`Y-m`). */
    public string $competence = '';

    /**
     * Selected period (`[Y-m-d, Y-m-d]`).
     *
     * @var array<int, string|null>
     */
    public array $period = [];

    /** Selected marketplace/account (see AccountFilter). */
    public string $account = AccountFilter::ALL;

    /**
     * Default the filters to the current month (Livewire trait mount hook).
     */
    public function mountWithReportFilters(): void
    {
        $this->competence = $this->competence !== '' ? $this->competence : PeriodFilter::currentCompetence();
        $this->period = $this->period !== [] ? $this->period : PeriodFilter::currentMonth();
    }
}
