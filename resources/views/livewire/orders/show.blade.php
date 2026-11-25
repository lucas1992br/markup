<div>
    <x-page-header :title="'Pedido '.$order->order_code" :subtitle="$order->marketplaceAccount->store_name.' ('.$order->marketplaceAccount->marketplace->name.')'">
        <x-button
            color="secondary"
            flat
            icon="arrow-left"
            text="Voltar"
            :href="route('orders.index')"
            wire:navigate
        />
    </x-page-header>

    <x-card class="mb-6">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Data da venda</dt>
                <dd class="font-medium">{{ $order->sold_at->format('d/m/Y') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Status</dt>
                <dd><x-badge :text="$order->orderStatus->name" :color="$order->orderStatus->generates_revenue ? 'green' : 'red'" light /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Valor bruto</dt>
                <dd class="font-medium"><x-money :value="$order->gross_amount" /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Tarifas</dt>
                <dd class="font-medium"><x-money :value="$order->fees" /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Frete</dt>
                <dd class="font-medium"><x-money :value="$order->seller_shipping" /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Outros descontos</dt>
                <dd class="font-medium"><x-money :value="$order->other_discounts" /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Líquido previsto</dt>
                <dd class="font-medium"><x-money :value="$order->expected_net_amount" /></dd>
            </div>
            @unless (\App\Support\Decimal::isZero($order->return_cost))
                <div>
                    <dt class="text-sm text-gray-500 dark:text-dark-300">Custo de devolução</dt>
                    <dd class="font-medium"><x-money :value="$order->return_cost" /></dd>
                </div>
            @endunless
            @if ($this->canViewMargins)
                <div data-test="order-margin-total">
                    <dt class="text-sm text-gray-500 dark:text-dark-300">MC do pedido</dt>
                    <dd class="flex items-center gap-2 font-medium">
                        <x-money :value="$this->marginTotal" />
                        @if ($this->hasPendingMargins)
                            <x-badge text="pendente" color="amber" light sm />
                        @endif
                    </dd>
                </div>
            @endif
        </dl>
    </x-card>

    <x-card header="Itens">
        <x-table :headers="$this->headers" :rows="$order->items">
            @interact('column_product', $row)
                @if ($row->product)
                    <div class="font-medium">{{ $row->product->sku }}</div>
                    <div class="text-xs text-gray-500 dark:text-dark-300">{{ $row->product->name }}</div>
                @else
                    <div class="flex flex-col gap-1" data-test="unlinked-item">
                        <x-badge text="não vinculado" color="amber" light sm />
                        <span class="text-xs text-gray-500 dark:text-dark-300">{{ $row->external_listing_code }}{{ $row->external_sku ? ' · '.$row->external_sku : '' }}{{ $row->external_variation !== '' ? ' · '.$row->external_variation : '' }}</span>
                        @can('link-skus')
                            <x-link :href="route('unlinked-skus.index')" text="Vincular SKU" sm wire:navigate data-test="link-pending-skus" />
                        @endcan
                    </div>
                @endif
            @endinteract

            @interact('column_quantity', $row)
                <span class="tabular-nums">{{ $row->quantity }}</span>
            @endinteract

            @interact('column_unit_price', $row)
                <x-money :value="$row->unit_price" />
            @endinteract

            @interact('column_gross_amount', $row)
                <x-money :value="$row->gross_amount" />
            @endinteract

            @interact('column_allocated_fees', $row)
                <x-money :value="$row->allocated_fees" />
            @endinteract

            @interact('column_allocated_shipping', $row)
                <x-money :value="$row->allocated_shipping" />
            @endinteract

            @interact('column_allocated_discounts', $row)
                <x-money :value="$row->allocated_discounts" />
            @endinteract

            @interact('column_net_amount', $row)
                <x-money :value="$row->net_amount" />
            @endinteract

            @interact('column_unit_cost', $row)
                <x-money :value="$row->unit_cost" />
            @endinteract

            @interact('column_packaging_cost', $row)
                <x-money :value="$row->packaging_cost" />
            @endinteract

            @interact('column_tax_amount', $row)
                <x-money :value="$row->tax_amount" />
            @endinteract

            @interact('column_contribution_margin', $row)
                @if ($row->contribution_margin !== null)
                    <x-money :value="$row->contribution_margin" data-test="item-margin" />
                @elseif ($row->product_id !== null)
                    <span class="text-sm text-amber-600 dark:text-amber-400" data-test="pending-parameters">{{ \App\Livewire\Orders\Show::PENDING_PARAMETERS_MESSAGE }}</span>
                @else
                    <span class="text-sm text-gray-500 dark:text-dark-300">—</span>
                @endif
            @endinteract
        </x-table>
    </x-card>
</div>
