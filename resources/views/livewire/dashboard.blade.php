@php
    $summary = $this->summary;
    $chart = $this->marginRateChart;
@endphp

<div>
    <x-page-header title="Dashboard" subtitle="Faturamento e margem de contribuição do mês.">
        <div class="w-full sm:w-48">
            <x-filters.competence label="Mês" wire:model.live="competence" data-test="filter-month" />
        </div>
    </x-page-header>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3" data-test="stats-cards">
        <x-stats title="Faturamento bruto" :number="\App\Support\Format::money($summary->grossAmount)" icon="banknotes" light data-test="stat-gross" />
        <x-stats title="Valor líquido" :number="\App\Support\Format::money($summary->netAmount)" icon="wallet" light data-test="stat-net" />
        <x-stats
            title="MC total"
            :number="\App\Support\Format::money($summary->contributionMarginTotal)"
            icon="chart-bar"
            :color="\App\Support\Format::isNegative($summary->contributionMarginTotal) ? 'red' : 'green'"
            light
            data-test="stat-margin"
        />
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-card>
            <div class="flex items-center justify-between gap-4" data-test="card-below-target">
                <div>
                    <p class="text-sm text-gray-500 dark:text-dark-300">SKUs abaixo da margem desejada</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ $summary->productsBelowTargetCount }}</p>
                </div>
                @can('use-pricing')
                    <x-button
                        text="Ver desvio de margem"
                        color="secondary"
                        outline
                        sm
                        :href="route('pricing.deviation', ['competence' => $competence, 'onlyBelowTarget' => 1])"
                        wire:navigate
                    />
                @endcan
            </div>
        </x-card>

        <x-card>
            <div class="flex items-center justify-between gap-4" data-test="card-unlinked">
                <div>
                    <p class="text-sm text-gray-500 dark:text-dark-300">SKUs não vinculados</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ $summary->unlinkedGroupsCount }}</p>
                </div>
                @can('link-skus')
                    <x-button text="Vincular SKUs" color="secondary" outline sm :href="route('unlinked-skus.index')" wire:navigate />
                @endcan
            </div>
        </x-card>
    </div>

    <x-card class="mt-4" header="MC % por marketplace">
        @if ($chart['series'] === [])
            <x-empty-state message="Sem vendas com MC calculada no mês." icon="chart-bar" />
        @else
            <div data-test="chart-margin-by-marketplace">
                <x-chart bar :series="$chart['series']" :labels="$chart['labels']" suffix="%" :decimals="2" :height="240" />
            </div>
        @endif
    </x-card>

    <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach ([
            ['title' => 'Top 10 SKUs por MC total', 'lines' => $summary->topSkus, 'test' => 'top-skus'],
            ['title' => '10 piores MC %', 'lines' => $summary->worstSkus, 'test' => 'worst-skus'],
        ] as $list)
            <x-card :header="$list['title']">
                @if ($list['lines']->isEmpty())
                    <x-empty-state message="Nenhuma venda vinculada no mês." />
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm" data-test="{{ $list['test'] }}">
                            <thead>
                                <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                                    <th class="py-2 pr-4 font-medium">SKU</th>
                                    <th class="py-2 pr-4 font-medium">Unidades</th>
                                    <th class="py-2 pr-4 font-medium">MC %</th>
                                    <th class="py-2 font-medium">MC total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-dark-600">
                                @foreach ($list['lines'] as $line)
                                    <tr wire:key="{{ $list['test'] }}-{{ $line->productId }}">
                                        <td class="py-2 pr-4">
                                            <div class="font-medium">{{ $line->sku }}</div>
                                            <div class="text-xs text-gray-500 dark:text-dark-300">{{ $line->name }}</div>
                                        </td>
                                        <td class="py-2 pr-4 tabular-nums">{{ $line->units }}</td>
                                        <td class="py-2 pr-4"><x-percent :value="$line->marginRate" /></td>
                                        <td class="py-2"><x-money :value="$line->contributionMarginTotal" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endforeach
    </div>
</div>
