<div>
    <x-page-header title="Desvio de margem" subtitle="Preço atual × preço sugerido e margem real × margem desejada de cada anúncio." />

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-filters.competence wire:model.live="competence" data-test="filter-competence" />
            <x-filters.marketplace-account wire:model.live="account" data-test="filter-account" />
            <div class="flex items-end pb-2">
                <x-toggle label="Somente abaixo da meta" wire:model.live="onlyBelowTarget" data-test="filter-below-target" />
            </div>
        </div>

        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            :filter="$this->tableFilter()"
            paginate
            loading
        >
            @interact('column_product', $row)
                <span class="font-medium">{{ $row->listing->product->sku }}</span>
                <span class="text-gray-500 dark:text-dark-300">— {{ $row->listing->product->name }}</span>
            @endinteract

            @interact('column_account', $row)
                {{ $row->listing->marketplaceAccount->marketplace->name }} — {{ $row->listing->marketplaceAccount->store_name }}
            @endinteract

            @interact('column_current_price', $row)
                <x-money :value="$row->currentPrice" />
            @endinteract

            @interact('column_suggested_price', $row)
                @if ($row->suggestedPrice->isAvailable())
                    <x-money :value="$row->suggestedPrice->price" />
                @elseif ($row->suggestedPrice->infeasible)
                    <x-badge text="Combinação inviável" color="red" light sm />
                @else
                    <span class="text-gray-400">—</span>
                @endif
            @endinteract

            @interact('column_real_margin', $row)
                @if ($row->isAvailable())
                    <x-percent :value="$row->realMargin" />
                @else
                    <x-badge :text="$row->warning()" color="amber" light sm data-test="row-warning-{{ $row->listing->id }}" />
                @endif
            @endinteract

            @interact('column_target_margin', $row)
                <x-percent :value="$row->targetMargin" />
            @endinteract

            @interact('column_deviation', $row)
                @if ($row->isBelowTarget())
                    <span class="inline-flex items-center gap-1 rounded bg-red-50 px-2 py-0.5 font-semibold dark:bg-red-900/30" data-test="below-target-{{ $row->listing->id }}">
                        <x-icon icon="arrow-trending-down" class="h-4 w-4 text-red-600 dark:text-red-400" />
                        <x-percent :value="$row->deviation" />
                    </span>
                @elseif ($row->isAvailable())
                    <x-percent :value="$row->deviation" class="text-green-700 dark:text-green-400" />
                @else
                    <span class="text-gray-400">—</span>
                @endif
            @endinteract
        </x-table>
    </x-card>
</div>
