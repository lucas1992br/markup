<div>
    <x-page-header title="Rentabilidade por SKU" subtitle="MC unitária, MC %, MC total e unidades por SKU e por marketplace, com médias ponderadas." />

    @if ($this->pending->unlinkedItemsCount > 0)
        <div class="mb-4" data-test="pending-unlinked">
            <x-alert color="amber" light>
                <span>
                    <x-money :value="$this->pending->unlinkedGrossAmount" /> em {{ $this->pending->unlinkedItemsCount }}
                    {{ $this->pending->unlinkedItemsCount === 1 ? 'item pendente' : 'itens pendentes' }} de vinculação não
                    {{ $this->pending->unlinkedItemsCount === 1 ? 'entra' : 'entram' }} nesta análise.
                </span>
                @can('link-skus')
                    <a href="{{ route('unlinked-skus.index') }}" wire:navigate class="ml-1 font-semibold underline" data-test="link-unlinked-skus">
                        Vincular SKUs
                    </a>
                @endcan
            </x-alert>
        </div>
    @endif

    @if ($this->pending->awaitingParametersItemsCount > 0)
        <div class="mb-4" data-test="pending-parameters">
            <x-alert color="secondary" light>
                <span>
                    <x-money :value="$this->pending->awaitingParametersGrossAmount" /> em {{ $this->pending->awaitingParametersItemsCount }}
                    {{ $this->pending->awaitingParametersItemsCount === 1 ? 'item aguarda' : 'itens aguardam' }} os parâmetros de precificação da competência.
                </span>
                @can('manage-pricing-parameters')
                    <a href="{{ route('pricing.parameters.index') }}" wire:navigate class="ml-1 font-semibold underline">Cadastrar parâmetros</a>
                @endcan
            </x-alert>
        </div>
    @endif

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2">
            <x-filters.period wire:model.live="period" data-test="filter-period" />
            <x-filters.marketplace-account wire:model.live="account" data-test="filter-account" />
        </div>

        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            expandable
            loading
        >
            @interact('column_sku', $row)
                <div class="font-medium" data-test="sku-row">{{ $row->sku }}</div>
                <div class="text-xs text-gray-500 dark:text-dark-300">{{ $row->name }}</div>
            @endinteract

            @interact('column_units', $row)
                <span class="tabular-nums">{{ $row->units }}</span>
            @endinteract

            @interact('column_gross_amount', $row)
                <x-money :value="$row->grossAmount" />
            @endinteract

            @interact('column_net_amount', $row)
                <x-money :value="$row->netAmount" />
            @endinteract

            @interact('column_margin_per_unit', $row)
                <x-money :value="$row->marginPerUnit" />
            @endinteract

            @interact('column_margin_rate', $row)
                <x-percent :value="$row->marginRate" />
            @endinteract

            @interact('column_contribution_margin_total', $row)
                <x-money :value="$row->contributionMarginTotal" class="font-semibold" />
            @endinteract

            @interact('sub_table', $row)
                <table class="w-full text-sm" data-test="marketplace-breakdown-{{ $row->productId }}">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                            <th class="py-1 pr-4 font-medium">Marketplace</th>
                            <th class="py-1 pr-4 font-medium">Unidades</th>
                            <th class="py-1 pr-4 font-medium">Faturamento bruto</th>
                            <th class="py-1 pr-4 font-medium">Valor líquido</th>
                            <th class="py-1 pr-4 font-medium">MC unitária</th>
                            <th class="py-1 pr-4 font-medium">MC %</th>
                            <th class="py-1 font-medium">MC total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->marketplaceBreakdown->get($row->productId, collect()) as $line)
                            <tr>
                                <td class="py-1 pr-4">{{ $line->marketplaceName }}</td>
                                <td class="py-1 pr-4 tabular-nums">{{ $line->units }}</td>
                                <td class="py-1 pr-4"><x-money :value="$line->grossAmount" /></td>
                                <td class="py-1 pr-4"><x-money :value="$line->netAmount" /></td>
                                <td class="py-1 pr-4"><x-money :value="$line->marginPerUnit" /></td>
                                <td class="py-1 pr-4"><x-percent :value="$line->marginRate" /></td>
                                <td class="py-1"><x-money :value="$line->contributionMarginTotal" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endinteract

            <x-slot:empty>
                <x-empty-state message="Nenhuma venda vinculada no período." icon="chart-bar" data-test="empty-state" />
            </x-slot:empty>
        </x-table>
    </x-card>

    @if ($this->accountTotals->isNotEmpty())
        <x-card class="mt-6" header="Totais por conta">
            <div class="overflow-x-auto">
                <table class="w-full text-sm" data-test="account-totals">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 dark:text-dark-300">
                            <th class="py-2 pr-4 font-medium">Conta</th>
                            <th class="py-2 pr-4 font-medium">Pedidos</th>
                            <th class="py-2 pr-4 font-medium">Faturamento bruto</th>
                            <th class="py-2 pr-4 font-medium">Valor líquido</th>
                            <th class="py-2 font-medium">MC total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-dark-600">
                        @foreach ($this->accountTotals as $accountTotal)
                            <tr wire:key="account-total-{{ $accountTotal->accountId }}">
                                <td class="py-2 pr-4">
                                    <div class="font-medium">{{ $accountTotal->storeName }}</div>
                                    <div class="text-xs text-gray-500 dark:text-dark-300">{{ $accountTotal->marketplaceName }}</div>
                                </td>
                                <td class="py-2 pr-4 tabular-nums">{{ $accountTotal->ordersCount }}</td>
                                <td class="py-2 pr-4"><x-money :value="$accountTotal->grossAmount" /></td>
                                <td class="py-2 pr-4"><x-money :value="$accountTotal->netAmount" /></td>
                                <td class="py-2"><x-money :value="$accountTotal->contributionMarginTotal" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</div>
