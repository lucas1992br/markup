<div>
    <x-page-header title="Anúncios" subtitle="Vínculo de cada anúncio das lojas com um produto interno.">
        <x-button icon="plus" text="Novo anúncio" wire:click="create" data-test="create-listing" />
    </x-page-header>

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:max-w-3xl">
            <x-select.styled
                label="Conta"
                wire:model.live="account"
                :options="$this->accountOptions"
                placeholder="Todas"
                searchable
                data-test="filter-account"
            />
            <x-select.styled
                label="Produto"
                wire:model.live="product"
                :options="$this->productOptions"
                placeholder="Todos"
                searchable
                data-test="filter-product"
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
                {{ $row->marketplaceAccount->marketplace->name }} — {{ $row->marketplaceAccount->store_name }}
            @endinteract

            @interact('column_marketplace_sku', $row)
                {{ $row->marketplace_sku ?? '—' }}
            @endinteract

            @interact('column_variation', $row)
                {{ $row->variation !== '' ? $row->variation : '—' }}
            @endinteract

            @interact('column_product', $row)
                <span class="font-medium">{{ $row->product->sku }}</span>
                <span class="text-gray-500 dark:text-dark-300">— {{ $row->product->name }}</span>
            @endinteract

            @interact('column_current_price', $row)
                @if ($row->current_price === null)
                    <span class="text-gray-400">—</span>
                @else
                    <x-money :value="$row->current_price" />
                @endif
            @endinteract

            @interact('column_action', $row)
                <div class="flex justify-end gap-1">
                    <x-button.circle
                        icon="pencil"
                        color="secondary"
                        flat
                        sm
                        wire:click="edit({{ $row->id }})"
                        title="Editar"
                        data-test="edit-listing-{{ $row->id }}"
                    />
                    <x-button.circle
                        icon="trash"
                        color="red"
                        flat
                        sm
                        wire:click="confirmDelete({{ $row->id }})"
                        title="Excluir"
                        data-test="delete-listing-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="listingModal" :title="$form->isEditing() ? 'Editar anúncio' : 'Novo anúncio'" size="2xl">
        <form id="listing-form" wire:submit="save" class="space-y-4">
            <x-select.styled
                label="Produto *"
                wire:model="form.product_id"
                :options="$this->productOptions"
                placeholder="Busque por SKU ou nome"
                searchable
                required
            />

            <x-select.styled
                label="Conta *"
                wire:model="form.marketplace_account_id"
                :options="$this->accountOptions"
                placeholder="Selecione a conta"
                searchable
                required
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Código do anúncio *" wire:model="form.listing_code" autocomplete="off" />
                <x-input label="SKU da plataforma" wire:model="form.marketplace_sku" autocomplete="off" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Variação" wire:model="form.variation" hint="Deixe em branco se o anúncio não tem variações." autocomplete="off" />
                <x-input label="Preço atual" wire:model="form.current_price" prefix="R$" inputmode="decimal" autocomplete="off" />
            </div>
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('listingModal', false)" />
            <x-button type="submit" form="listing-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
