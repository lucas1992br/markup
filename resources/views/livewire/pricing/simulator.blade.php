@php
    $parameters = $this->parameters;
    $markup = $this->markup;
@endphp

<div>
    <x-page-header title="Simulador de preço" subtitle="Markup e preço sugerido em cada conta, com os parâmetros da competência e as taxas vigentes." />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card header="Entrada">
            <div class="space-y-4">
                <x-select.styled
                    label="Produto"
                    wire:model.live="product"
                    :options="$this->productOptions"
                    placeholder="Custo livre"
                    searchable
                    data-test="select-product"
                />

                <x-input
                    label="Custo *"
                    wire:model.live.debounce.400ms="cost"
                    prefix="R$"
                    inputmode="decimal"
                    hint="Custo vigente do produto ou um custo livre."
                    autocomplete="off"
                    data-test="input-cost"
                />

                <x-input
                    label="Embalagem"
                    wire:model.live.debounce.400ms="packaging"
                    prefix="R$"
                    inputmode="decimal"
                    autocomplete="off"
                    data-test="input-packaging"
                />

                <x-filters.competence wire:model.live="competence" data-test="filter-competence" />

                @if ($costWarning)
                    <x-alert color="amber" light>{{ $costWarning }}</x-alert>
                @endif
            </div>
        </x-card>

        <div class="space-y-6 lg:col-span-2">
            @if ($parameters === null)
                <div data-test="missing-parameters-warning">
                    <x-alert color="amber" light>
                        Competência sem parâmetros de precificação ({{ \App\Support\Format::competence($this->competenceMonth()) }}).
                        @can('manage-pricing-parameters')
                            <x-link :href="route('pricing.parameters.index', ['competence' => $competence])" text="Cadastrar parâmetros" wire:navigate data-test="parameters-link" />
                        @endcan
                    </x-alert>
                </div>
            @endif

            <x-card header="Markup">
                @if ($parameters)
                    <dl class="mb-4 grid gap-3 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">DF%</dt>
                            <dd><x-percent :value="$parameters->fixed_expense_rate" /></dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">DV% (imposto + outras)</dt>
                            <dd><x-percent :value="\App\Services\Pricing\MarkupCalculator::variableExpenseRate($parameters)" /></dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">Margem desejada</dt>
                            <dd><x-percent :value="$parameters->target_margin_rate" /></dd>
                        </div>
                    </dl>
                @endif

                @if ($this->costValue === null)
                    <x-empty-state message="Escolha um produto ou informe o custo para simular." icon="calculator" />
                @elseif ($this->isMarkupInfeasible)
                    <x-alert color="red" light>
                        Combinação inviável: DF% + DV% + margem desejada somam 100% ou mais.
                    </x-alert>
                @elseif ($markup)
                    <dl class="grid gap-3 text-sm sm:grid-cols-3" data-test="markup">
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">Divisor</dt>
                            <dd class="text-lg font-semibold tabular-nums">{{ str_replace('.', ',', $markup->divisor) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">Multiplicador</dt>
                            <dd class="text-lg font-semibold tabular-nums">{{ str_replace('.', ',', $markup->multiplier) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500 dark:text-dark-300">Preço-base</dt>
                            <dd class="text-lg font-semibold"><x-money :value="$markup->basePrice" /></dd>
                        </div>
                    </dl>
                @else
                    <p class="text-sm text-gray-500 dark:text-dark-300">Cadastre os parâmetros da competência para ver o markup.</p>
                @endif
            </x-card>

            @if ($this->costValue !== null)
                <x-card header="Preço sugerido por conta">
                    @if ($this->accountPrices === [])
                        <x-empty-state message="Nenhuma conta ativa cadastrada." />
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-dark-600">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-dark-300">
                                        <th class="px-3 py-2 font-medium">Conta</th>
                                        <th class="px-3 py-2 text-right font-medium">Comissão</th>
                                        <th class="px-3 py-2 text-right font-medium">Tarifa fixa</th>
                                        <th class="px-3 py-2 text-right font-medium">Frete médio</th>
                                        <th class="px-3 py-2 text-right font-medium">Preço sugerido</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-dark-700">
                                    @foreach ($this->accountPrices as $row)
                                        @php($suggested = $row['suggestedPrice'])
                                        <tr wire:key="account-{{ $row['account']->id }}" data-test="account-row-{{ $row['account']->id }}">
                                            <td class="px-3 py-2">{{ $row['account']->marketplace->name }} — {{ $row['account']->store_name }}</td>
                                            <td class="px-3 py-2 text-right"><x-percent :value="$row['commissionRate']" /></td>
                                            <td class="px-3 py-2 text-right"><x-money :value="$row['fixedFee']" /></td>
                                            <td class="px-3 py-2 text-right"><x-money :value="$row['averageShipping']" /></td>
                                            <td class="px-3 py-2 text-right">
                                                @if ($suggested->isAvailable())
                                                    <x-money :value="$suggested->price" class="font-semibold" />
                                                @elseif ($suggested->infeasible)
                                                    <x-badge text="Combinação inviável" color="red" light />
                                                @elseif ($suggested->missingParameters)
                                                    <x-badge text="Competência sem parâmetros" color="amber" light />
                                                @else
                                                    <x-badge text="Conta sem taxa cadastrada" color="amber" light />
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
            @endif
        </div>
    </div>
</div>
