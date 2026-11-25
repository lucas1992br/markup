@php
    use App\Support\Format;

    $evolution = $this->evolution;
    $chart = $this->chart;
@endphp

<div>
    <x-page-header title="Evolução de margem" subtitle="MC % mensal ponderada do SKU nos últimos 12 meses, por marketplace e consolidada." />

    <x-card>
        <div class="mb-4 sm:max-w-md">
            <x-select.styled
                label="SKU"
                wire:model.live="product"
                :options="$this->productOptions"
                placeholder="Selecione um SKU"
                searchable
                data-test="select-product"
            />
        </div>

        @if ($evolution === null)
            <x-empty-state message="Selecione um SKU para ver a evolução da margem." icon="arrow-trending-up" data-test="empty-state" />
        @elseif (! $evolution->hasSales())
            <x-empty-state message="Nenhuma venda com MC calculada nos últimos 12 meses." icon="arrow-trending-up" data-test="no-sales" />
        @else
            <div data-test="evolution-chart">
                <x-chart
                    line
                    :labels="$chart['labels']"
                    :series="$chart['series']"
                    suffix="%"
                    :decimals="2"
                    :height="280"
                    curve="straight"
                    grid
                    legend
                    tooltip
                    markers
                />
            </div>

            <p class="mt-2 text-xs text-gray-500 dark:text-dark-300">Meses sem venda aparecem como lacuna na linha, não como zero.</p>

            <div class="mt-6 overflow-x-auto">
                <table class="w-full text-sm" data-test="evolution-table">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                            <th class="py-2 pr-4 font-medium">Competência</th>
                            @foreach (array_keys($evolution->byMarketplace) as $marketplaceName)
                                <th class="py-2 pr-4 font-medium">{{ $marketplaceName }}</th>
                            @endforeach
                            <th class="py-2 pr-4 font-medium">Consolidado</th>
                            <th class="py-2 font-medium">Margem desejada</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-dark-600">
                        @foreach ($evolution->months as $index => $month)
                            <tr wire:key="month-{{ $month->format('Y-m') }}">
                                <td class="py-2 pr-4 tabular-nums">{{ Format::competence($month) }}</td>
                                @foreach ($evolution->byMarketplace as $rates)
                                    <td class="py-2 pr-4"><x-percent :value="$rates[$index]" /></td>
                                @endforeach
                                <td class="py-2 pr-4 font-semibold"><x-percent :value="$evolution->consolidated[$index]" /></td>
                                <td class="py-2"><x-percent :value="$evolution->targetMargins[$index]" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
