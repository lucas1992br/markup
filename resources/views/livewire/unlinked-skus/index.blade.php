<div>
    <x-page-header title="SKUs não vinculados" subtitle="Itens importados sem produto interno, agrupados por anúncio. Vincule para calcular a margem." />

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:max-w-xl">
            <x-select.styled
                label="Conta"
                wire:model.live="account"
                :options="$this->accountOptions"
                placeholder="Todas"
                searchable
                data-test="filter-account"
            />
        </div>

        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            :filter="$this->tableFilter()"
            paginate
            loading
        >
            @interact('column_account', $row)
                {{ $this->accountLabel((int) $row->marketplace_account_id) }}
            @endinteract

            @interact('column_external_sku', $row)
                {{ $row->external_sku ?? '—' }}
            @endinteract

            @interact('column_external_variation', $row)
                {{ $row->external_variation !== '' ? $row->external_variation : '—' }}
            @endinteract

            @interact('column_items_count', $row)
                <span class="tabular-nums" data-test="items-count">{{ $row->items_count }}</span>
            @endinteract

            @interact('column_gross_total', $row)
                <x-money :value="$row->gross_total" data-test="gross-total" />
            @endinteract

            @interact('column_action', $row)
                @php($groupKey = $this->groupKey($row))
                <div class="flex justify-end gap-2">
                    <x-button
                        icon="link"
                        text="Vincular"
                        sm
                        wire:click="openLink('{{ $groupKey }}')"
                        data-test="link-group"
                    />
                    @can('manage-products')
                        <x-button
                            icon="plus"
                            text="Criar produto e vincular"
                            color="secondary"
                            sm
                            outline
                            wire:click="openCreateProduct('{{ $groupKey }}')"
                            data-test="create-product-and-link"
                        />
                    @endcan
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="linkModal" title="Vincular a um produto" size="lg">
        @if ($group)
            <p class="mb-4 text-sm text-gray-600 dark:text-dark-300">
                Anúncio <strong>{{ $group['external_listing_code'] }}</strong>
                @if ($group['external_variation'] !== '')
                    — variação <strong>{{ $group['external_variation'] }}</strong>
                @endif
                em {{ $this->accountLabel($group['marketplace_account_id']) }}.
            </p>
        @endif

        <form id="link-form" wire:submit="link">
            <x-select.styled
                label="Produto *"
                wire:model="productId"
                :options="$this->productOptions"
                placeholder="Busque por SKU ou nome"
                searchable
                required
            />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('linkModal', false)" />
            <x-button type="submit" form="link-form" text="Vincular" loading="link" />
        </x-slot:footer>
    </x-modal>

    @can('manage-products')
        <x-modal wire="productModal" title="Criar produto e vincular" size="2xl">
            <form id="create-product-form" wire:submit="createProductAndLink" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input label="SKU *" wire:model="productForm.sku" autocomplete="off" />
                    <x-input label="Nome *" wire:model="productForm.name" autocomplete="off" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input label="Custo de reposição *" wire:model="productForm.replacement_cost" prefix="R$" inputmode="decimal" autocomplete="off" />
                    <x-date label="Vigente desde *" wire:model="productForm.cost_effective_from" format="DD/MM/YYYY" />
                </div>

                <x-input label="Embalagem *" wire:model="productForm.packaging_cost" prefix="R$" inputmode="decimal" autocomplete="off" />
            </form>

            <x-slot:footer>
                <x-button color="secondary" flat text="Cancelar" wire:click="$set('productModal', false)" />
                <x-button type="submit" form="create-product-form" text="Criar e vincular" loading="createProductAndLink" />
            </x-slot:footer>
        </x-modal>
    @endcan
</div>
