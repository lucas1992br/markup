@php
    $basis = $this->basis;
    $parameters = $this->parameters;
@endphp

<div>
    <x-page-header title="Parâmetros de precificação" subtitle="DF%, imposto, outras despesas variáveis e margem desejada de cada competência." />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2">
            <form id="parameters-form" wire:submit="save" class="space-y-6">
                <div class="max-w-xs">
                    <x-filters.competence wire:model.live="competence" data-test="filter-competence" />
                </div>

                <section class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-dark-50">Despesas fixas (DF%)</h2>

                        @if ($parameters?->is_fixed_expense_rate_manual)
                            <x-badge text="DF% manual" color="amber" data-test="manual-rate-badge" />
                        @elseif ($parameters)
                            <x-badge text="DF% calculado" color="green" light />
                        @endif
                    </div>

                    @if ($basis->isAvailable())
                        <dl class="grid gap-3 text-sm sm:grid-cols-2" data-test="rate-basis">
                            <div>
                                <dt class="text-gray-500 dark:text-dark-300">DF% calculado</dt>
                                <dd class="font-semibold"><x-percent :value="$basis->rate" /></dd>
                            </div>
                            <div>
                                <dt class="text-gray-500 dark:text-dark-300">Despesas fixas do mês</dt>
                                <dd><x-money :value="$basis->totalExpenses" /></dd>
                            </div>
                            <div>
                                <dt class="text-gray-500 dark:text-dark-300">Média do faturamento bruto</dt>
                                <dd><x-money :value="$basis->averageRevenue" /></dd>
                            </div>
                            <div>
                                <dt class="text-gray-500 dark:text-dark-300">Meses usados ({{ count($basis->monthsUsed) }} de até {{ $basis->windowMonths }})</dt>
                                <dd>{{ collect($basis->monthsUsed)->map(fn ($month) => \App\Support\Format::competence($month))->join(', ') }}</dd>
                            </div>
                        </dl>
                    @else
                        <x-alert color="amber" light data-test="no-history-warning">
                            {{ \App\Services\Pricing\PricingParameterService::NO_HISTORY_MESSAGE }}
                            Despesas fixas do mês: <x-money :value="$basis->totalExpenses" />.
                        </x-alert>
                    @endif

                    <x-toggle
                        label="Definir DF% manualmente"
                        wire:model.live="is_fixed_expense_rate_manual"
                        :disabled="! $basis->isAvailable()"
                        data-test="toggle-manual-rate"
                    />

                    @if ($is_fixed_expense_rate_manual || ! $basis->isAvailable())
                        <div class="max-w-xs">
                            <x-input
                                label="DF% manual *"
                                wire:model="manual_fixed_expense_percent"
                                suffix="%"
                                inputmode="decimal"
                                hint="De 0 a 100, ex.: 12,5."
                                autocomplete="off"
                            />
                        </div>
                    @endif
                </section>

                <section class="grid gap-4 sm:grid-cols-3">
                    <x-input label="Imposto *" wire:model="tax_percent" suffix="%" inputmode="decimal" hint="De 0 a 100." autocomplete="off" />
                    <x-input label="Outras DV *" wire:model="other_variable_expense_percent" suffix="%" inputmode="decimal" hint="De 0 a 100." autocomplete="off" />
                    <x-input label="Margem desejada *" wire:model="target_margin_percent" suffix="%" inputmode="decimal" hint="De 0 a 100." autocomplete="off" />
                </section>

                <p class="text-xs text-gray-500 dark:text-dark-300">
                    Ao cadastrar a competência ou alterar o imposto, o imposto e a margem de contribuição dos itens vendidos no mês são recalculados.
                </p>

                <div class="flex justify-end">
                    <x-button type="submit" text="Salvar parâmetros" loading="save" data-test="save-parameters" />
                </div>
            </form>
        </x-card>

        <x-card header="Competências cadastradas">
            @if ($this->registered->isEmpty())
                <x-empty-state message="Nenhuma competência cadastrada." />
            @else
                <x-table :headers="$this->headers" :rows="$this->registered">
                    @interact('column_competence_month', $row)
                        {{ \App\Support\Format::competence($row->competence_month) }}
                    @endinteract

                    @interact('column_fixed_expense_rate', $row)
                        <x-percent :value="$row->fixed_expense_rate" />
                        @if ($row->is_fixed_expense_rate_manual)
                            <x-badge text="manual" color="amber" sm light />
                        @endif
                    @endinteract

                    @interact('column_tax_rate', $row)
                        <x-percent :value="$row->tax_rate" />
                    @endinteract

                    @interact('column_other_variable_expense_rate', $row)
                        <x-percent :value="$row->other_variable_expense_rate" />
                    @endinteract

                    @interact('column_target_margin_rate', $row)
                        <x-percent :value="$row->target_margin_rate" />
                    @endinteract

                    @interact('column_action', $row)
                        <x-button.circle
                            icon="pencil"
                            color="secondary"
                            flat
                            sm
                            wire:click="selectCompetence('{{ $row->competence_month->format('Y-m') }}')"
                            title="Editar"
                        />
                    @endinteract
                </x-table>
            @endif
        </x-card>
    </div>
</div>
