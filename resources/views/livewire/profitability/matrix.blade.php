@php
    use App\Services\Profitability\MatrixQuadrant;
    use App\Support\Format;

    $matrix = $this->matrix;
    $plot = $this->plot;
    $quadrantColors = [
        MatrixQuadrant::Protect->value => ['dot' => 'bg-green-500', 'badge' => 'green'],
        MatrixQuadrant::ReviewPrice->value => ['dot' => 'bg-amber-500', 'badge' => 'amber'],
        MatrixQuadrant::Invest->value => ['dot' => 'bg-blue-500', 'badge' => 'blue'],
        MatrixQuadrant::Evaluate->value => ['dot' => 'bg-red-500', 'badge' => 'red'],
    ];
    $volumeCutLabel = $matrix->volumeCut === null ? null : str_replace('.', ',', $matrix->volumeCut).' un';
@endphp

<div>
    <x-page-header title="Matriz volume × margem" subtitle="Unidades vendidas × MC % ponderada de cada SKU, com a ação recomendada por quadrante." />

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2">
            <x-filters.period wire:model.live="period" data-test="filter-period" />
            <x-filters.marketplace-account wire:model.live="account" data-test="filter-account" />
        </div>

        @if ($matrix->isEmpty())
            <x-empty-state message="Nenhuma venda vinculada no período." icon="squares-2x2" data-test="empty-state" />
        @else
            <div class="mb-3 flex flex-wrap gap-x-6 gap-y-1 text-sm text-gray-600 dark:text-dark-300" data-test="cuts">
                <span>Corte de volume (mediana de unidades): <strong class="tabular-nums" data-test="volume-cut">{{ $volumeCutLabel }}</strong></span>
                <span>
                    Corte de margem ({{ $matrix->isMarginCutMedian ? 'mediana de MC %' : 'margem desejada da competência' }}):
                    <strong data-test="margin-cut">{{ Format::percent($matrix->marginCut) }}</strong>
                </span>
            </div>

            @if ($matrix->isMarginCutMedian)
                <div class="mb-4" data-test="median-margin-warning">
                    <x-alert color="amber" light>
                        A competência final do período não tem parâmetros de precificação; o corte de margem usa a mediana de MC % dos SKUs.
                    </x-alert>
                </div>
            @endif

            <div class="flex gap-2" data-test="scatter-plot">
                <div class="flex w-14 shrink-0 flex-col justify-between py-1 text-right text-xs text-gray-500 dark:text-dark-300">
                    <span>{{ Format::percent((string) $plot['maxRate']) }}</span>
                    <span>MC %</span>
                    <span>{{ Format::percent((string) $plot['minRate']) }}</span>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="relative h-64 w-full rounded-md border border-gray-200 bg-gray-50 sm:h-80 dark:border-dark-600 dark:bg-dark-800">
                        <div class="absolute inset-3">
                            @if ($plot['volumeCutX'] !== null)
                                <div class="absolute inset-y-0 border-l-2 border-dashed border-gray-400 dark:border-dark-400" style="left: {{ $plot['volumeCutX'] }}%" data-test="volume-cut-line">
                                    <span class="absolute -top-3 ml-1 whitespace-nowrap rounded bg-white px-1 text-[10px] text-gray-600 dark:bg-dark-700 dark:text-dark-200">{{ $volumeCutLabel }}</span>
                                </div>
                            @endif

                            @if ($plot['marginCutY'] !== null)
                                <div class="absolute inset-x-0 border-t-2 border-dashed border-gray-400 dark:border-dark-400" style="bottom: {{ $plot['marginCutY'] }}%" data-test="margin-cut-line">
                                    <span class="absolute right-0 -top-4 whitespace-nowrap rounded bg-white px-1 text-[10px] text-gray-600 dark:bg-dark-700 dark:text-dark-200">{{ Format::percent($matrix->marginCut) }}</span>
                                </div>
                            @endif

                            @foreach ($plot['points'] as $point)
                                <div
                                    wire:key="point-{{ $point['sku'] }}"
                                    class="group absolute -translate-x-1/2 translate-y-1/2"
                                    style="left: {{ $point['x'] }}%; bottom: {{ $point['y'] }}%"
                                >
                                    <span class="block h-3 w-3 rounded-full ring-2 ring-white dark:ring-dark-800 {{ $quadrantColors[$point['quadrant']]['dot'] }}"></span>
                                    <span class="pointer-events-none absolute bottom-4 left-1/2 z-10 hidden -translate-x-1/2 whitespace-nowrap rounded bg-gray-900 px-2 py-1 text-xs text-white group-hover:block">
                                        {{ $point['sku'] }} · {{ $point['units'] }} un · {{ Format::percent($point['marginRate']) }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-1 flex justify-between text-xs text-gray-500 dark:text-dark-300">
                        <span>0</span>
                        <span>Unidades vendidas</span>
                        <span>{{ $plot['maxUnits'] }}</span>
                    </div>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-4 text-xs text-gray-600 dark:text-dark-300">
                @foreach (MatrixQuadrant::cases() as $quadrant)
                    <span class="flex items-center gap-1">
                        <span class="inline-block h-2.5 w-2.5 rounded-full {{ $quadrantColors[$quadrant->value]['dot'] }}"></span>
                        {{ $quadrant->label() }}
                    </span>
                @endforeach
            </div>
        @endif
    </x-card>

    @if (! $matrix->isEmpty())
        <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($matrix->byQuadrant() as $quadrantValue => $points)
                @php($quadrant = MatrixQuadrant::from($quadrantValue))
                <x-card>
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <p class="font-semibold">{{ $quadrant->label() }}</p>
                            <p class="text-xs text-gray-500 dark:text-dark-300">{{ $quadrant->description() }}</p>
                        </div>
                        <x-badge :text="$points->count().' '.($points->count() === 1 ? 'SKU' : 'SKUs')" :color="$quadrantColors[$quadrantValue]['badge']" light />
                    </div>

                    @if ($points->isEmpty())
                        <p class="text-sm text-gray-500 dark:text-dark-300">Nenhum SKU neste quadrante.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm" data-test="quadrant-{{ $quadrantValue }}">
                                <thead>
                                    <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                                        <th class="py-2 pr-4 font-medium">SKU</th>
                                        <th class="py-2 pr-4 font-medium">Unidades</th>
                                        <th class="py-2 pr-4 font-medium">MC %</th>
                                        <th class="py-2 font-medium">MC total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-dark-600">
                                    @foreach ($points as $point)
                                        <tr wire:key="quadrant-{{ $quadrantValue }}-{{ $point->line->productId }}">
                                            <td class="py-2 pr-4">
                                                <div class="font-medium">{{ $point->line->sku }}</div>
                                                <div class="text-xs text-gray-500 dark:text-dark-300">{{ $point->line->name }}</div>
                                            </td>
                                            <td class="py-2 pr-4 tabular-nums">{{ $point->line->units }}</td>
                                            <td class="py-2 pr-4"><x-percent :value="$point->line->marginRate" /></td>
                                            <td class="py-2"><x-money :value="$point->line->contributionMarginTotal" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
</div>
