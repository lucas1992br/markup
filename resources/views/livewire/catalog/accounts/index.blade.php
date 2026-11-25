<div>
    <x-page-header title="Contas" subtitle="Lojas da empresa em cada marketplace.">
        <x-button icon="plus" text="Nova conta" wire:click="create" data-test="create-account" />
    </x-page-header>

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:max-w-xl">
            <x-select.styled
                label="Marketplace"
                wire:model.live="marketplace"
                :options="$this->marketplaceOptions"
                placeholder="Todos"
                data-test="filter-marketplace"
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
            @interact('column_marketplace', $row)
                {{ $row->marketplace->name }}
            @endinteract

            @interact('column_is_active', $row)
                @if ($row->is_active)
                    <x-badge text="Ativo" color="green" light />
                @else
                    <x-badge text="Inativo" color="red" light data-test="inactive-badge" />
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
                        data-test="edit-account-{{ $row->id }}"
                    />
                    <x-button.circle
                        icon="trash"
                        color="red"
                        flat
                        sm
                        wire:click="confirmDelete({{ $row->id }})"
                        title="Excluir"
                        data-test="delete-account-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="accountModal" :title="$form->isEditing() ? 'Editar conta' : 'Nova conta'" size="lg">
        <form id="account-form" wire:submit="save" class="space-y-4">
            <x-select.styled
                label="Marketplace *"
                wire:model="form.marketplace_id"
                :options="$this->marketplaceIdOptions"
                placeholder="Selecione o marketplace"
                required
            />

            <x-input label="Nome da loja *" wire:model="form.store_name" autocomplete="off" />

            <x-toggle label="Ativo" wire:model="form.is_active" />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('accountModal', false)" />
            <x-button type="submit" form="account-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
