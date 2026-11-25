<div>
    <x-page-header title="Pedidos" subtitle="Pedidos importados por conta. Somente leitura." />

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-filters.marketplace-account wire:model.live="account" data-test="filter-account" />

            <x-select.styled
                label="Status"
                wire:model.live="status"
                :options="$this->statusOptions"
                placeholder="Todos"
                data-test="filter-status"
            />

            <x-filters.period wire:model.live="period" data-test="filter-period" />
        </div>

        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            :filter="$this->tableFilter()"
            paginate
            loading
        >
            @interact('column_sold_at', $row)
                <span class="whitespace-nowrap">{{ $row->sold_at->format('d/m/Y') }}</span>
            @endinteract

            @interact('column_account', $row)
                <div class="font-medium">{{ $row->marketplaceAccount->store_name }}</div>
                <div class="text-xs text-gray-500 dark:text-dark-300">{{ $row->marketplaceAccount->marketplace->name }}</div>
            @endinteract

            @interact('column_order_code', $row)
                <span class="font-mono text-sm" data-test="order-code">{{ $row->order_code }}</span>
            @endinteract

            @interact('column_status', $row)
                <x-badge :text="$row->orderStatus->name" :color="$row->orderStatus->generates_revenue ? 'green' : 'red'" light />
            @endinteract

            @interact('column_gross_amount', $row)
                <x-money :value="$row->gross_amount" />
            @endinteract

            @interact('column_fees', $row)
                <x-money :value="$row->fees" />
            @endinteract

            @interact('column_seller_shipping', $row)
                <x-money :value="$row->seller_shipping" />
            @endinteract

            @interact('column_expected_net_amount', $row)
                <x-money :value="$row->expected_net_amount" />
            @endinteract

            @interact('column_contribution_margin_total', $row)
                <div class="flex items-center gap-2" data-test="order-margin">
                    @if ($row->contribution_margin_total !== null)
                        <x-money :value="$row->contribution_margin_total" />
                    @endif
                    @if ($row->pending_margin_items_count > 0)
                        <x-badge text="pendente" color="amber" light sm title="Há itens sem MC calculada (não vinculados ou sem parâmetros da competência)" />
                    @endif
                </div>
            @endinteract

            @interact('column_action', $row)
                <div class="flex justify-end">
                    <x-button.circle
                        icon="eye"
                        color="secondary"
                        flat
                        sm
                        :href="route('orders.show', $row)"
                        wire:navigate
                        title="Detalhes"
                        data-test="show-order-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>
</div>
