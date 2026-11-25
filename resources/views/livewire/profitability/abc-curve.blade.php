@php
    $curve = $this->curve;
    $counts = $curve->classCounts();
    $classColors = ['A' => 'green', 'B' => 'amber', 'C' => 'secondary'];
@endphp

<div>
    <x-page-header title="Curva ABC" subtitle="SKUs classificados pela margem de contribuição total acumulada (não pelo faturamento)." />

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2">
            <x-filters.period wire:model.live="period" data-test="filter-period" />
            <x-filters.marketplace-account wire:model.live="account" data-test="filter-account" />
        </div>

        @if ($curve->isEmpty())
            <x-empty-state message="Nenhuma venda vinculada no período." icon="chart-pie" data-test="empty-state" />
        @else
            <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-3" data-test="class-summary">
                @foreach ($counts as $class => $count)
                    <div class="rounded-lg border border-gray-200 p-4 dark:border-dark-600" data-test="summary-{{ $class }}">
                        <p class="text-sm text-gray-500 dark:text-dark-300">
                            Classe {{ $class }}
                            @if ($class === 'A')
                                (até {{ \App\Support\Format::percent((string) $curve->classALimit) }})
                            @elseif ($class === 'B')
                                (até {{ \App\Support\Format::percent((string) $curve->classBLimit) }})
                            @else
                                (restante)
                            @endif
                        </p>
                        <p class="text-2xl font-semibold tabular-nums">{{ $count }} {{ $count === 1 ? 'SKU' : 'SKUs' }}</p>
                    </div>
                @endforeach
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm" data-test="abc-table">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                            <th class="py-2 pr-4 font-medium">Classe</th>
                            <th class="py-2 pr-4 font-medium">SKU</th>
                            <th class="py-2 pr-4 font-medium">MC total</th>
                            <th class="py-2 pr-4 font-medium">% do total</th>
                            <th class="py-2 font-medium">% acumulado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-dark-600">
                        @foreach ($curve->items as $item)
                            <tr
                                wire:key="abc-{{ $item->line->productId }}"
                                @class(['bg-red-50 dark:bg-red-900/20' => $item->isNegativeMargin])
                                data-test="abc-row-{{ $item->line->sku }}" data-class="{{ $item->class->value }}"
                            >
                                <td class="py-2 pr-4">
                                    <x-badge :text="$item->class->value" :color="$classColors[$item->class->value]" light />
                                </td>
                                <td class="py-2 pr-4">
                                    <div class="font-medium">{{ $item->line->sku }}</div>
                                    <div class="text-xs text-gray-500 dark:text-dark-300">{{ $item->line->name }}</div>
                                    @if ($item->isNegativeMargin)
                                        <x-badge text="MC negativa" color="red" light xs data-test="negative-margin" />
                                    @endif
                                </td>
                                <td class="py-2 pr-4"><x-money :value="$item->line->contributionMarginTotal" class="font-semibold" /></td>
                                <td class="py-2 pr-4"><x-percent :value="$item->share" /></td>
                                <td class="py-2"><x-percent :value="$item->cumulativeShare" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
