<div>
    <x-page-header title="Taxas" subtitle="Comissão, tarifa fixa e frete médio de cada conta, com histórico de vigência.">
        <x-button icon="plus" text="Nova taxa" wire:click="create" data-test="create-fee" />
    </x-page-header>

    <x-alert color="secondary" light class="mb-4">
        Taxas são informativas e de simulação: a margem de contribuição sempre usa os valores reais importados do marketplace.
    </x-alert>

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
            :filter="['quantity' => 'quantity']"
            paginate
            loading
        >
            @interact('column_account', $row)
                {{ $row->marketplaceAccount->marketplace->name }} — {{ $row->marketplaceAccount->store_name }}
            @endinteract

            @interact('column_effective_from', $row)
                {{ $row->effective_from->format('d/m/Y') }}
            @endinteract

            @interact('column_commission_rate', $row)
                <x-percent :value="$row->commission_rate" />
            @endinteract

            @interact('column_fixed_fee', $row)
                <x-money :value="$row->fixed_fee" />
            @endinteract

            @interact('column_average_shipping', $row)
                <x-money :value="$row->average_shipping" />
            @endinteract

            @interact('column_status', $row)
                @if ($this->isCurrent($row))
                    <x-badge text="Vigente" color="green" data-test="current-fee-{{ $row->id }}" />
                @elseif ($row->effective_from->isFuture())
                    <x-badge text="Futura" color="blue" light />
                @else
                    <x-badge text="Histórico" color="gray" light />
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
                        data-test="edit-fee-{{ $row->id }}"
                    />
                    <x-button.circle
                        icon="trash"
                        color="red"
                        flat
                        sm
                        wire:click="confirmDelete({{ $row->id }})"
                        title="Excluir"
                        data-test="delete-fee-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="feeModal" :title="$form->isEditing() ? 'Editar taxa' : 'Nova taxa'" size="lg">
        <form id="fee-form" wire:submit="save" class="space-y-4">
            <x-select.styled
                label="Conta *"
                wire:model="form.marketplace_account_id"
                :options="$this->accountOptions"
                placeholder="Selecione a conta"
                searchable
                required
            />

            <x-input
                label="Comissão *"
                wire:model="form.commission_percent"
                suffix="%"
                inputmode="decimal"
                hint="De 0 a 100, ex.: 16 ou 16,5."
                autocomplete="off"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Tarifa fixa *" wire:model="form.fixed_fee" prefix="R$" inputmode="decimal" autocomplete="off" />
                <x-input label="Frete médio *" wire:model="form.average_shipping" prefix="R$" inputmode="decimal" autocomplete="off" />
            </div>

            <x-date label="Vigente desde *" wire:model="form.effective_from" format="DD/MM/YYYY" />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('feeModal', false)" />
            <x-button type="submit" form="fee-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
