<?php

namespace Tests\Fixtures\Livewire;

use App\Livewire\Concerns\WithReportFilters;
use Livewire\Component;

/**
 * Minimal report screen wiring the shared filter components to WithReportFilters.
 */
class ReportFiltersFixture extends Component
{
    use WithReportFilters;

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <x-filters.competence wire:model.live="competence" />
                <x-filters.period wire:model.live="period" />
                <x-filters.marketplace-account wire:model.live="account" />
            </div>
            BLADE;
    }
}
