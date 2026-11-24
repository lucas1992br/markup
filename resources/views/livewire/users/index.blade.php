<div>
    <x-page-header title="Usuários" subtitle="Acesso da equipe e perfil de cada usuário.">
        <x-button icon="plus" text="Novo usuário" wire:click="create" data-test="create-user" />
    </x-page-header>

    <x-card>
        <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:max-w-xl">
            <x-select.styled
                label="Perfil"
                wire:model.live="role"
                :options="$this->roleOptions"
                placeholder="Todos"
                data-test="filter-role"
            />

            <x-select.styled
                label="Status"
                wire:model.live="status"
                :options="$this->statusOptions"
                placeholder="Todos"
                data-test="filter-status"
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
            @interact('column_role', $row)
                {{ $row->roleLabel() ?? '—' }}
            @endinteract

            @interact('column_is_active', $row)
                @if ($row->is_active)
                    <x-badge text="Ativo" color="green" light />
                @else
                    <x-badge text="Inativo" color="red" light data-test="inactive-badge" />
                @endif
            @endinteract

            @interact('column_action', $row)
                <x-button.circle
                    icon="pencil"
                    color="secondary"
                    flat
                    sm
                    wire:click="edit({{ $row->id }})"
                    title="Editar"
                    data-test="edit-user-{{ $row->id }}"
                />
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="userModal" :title="$form->isEditing() ? 'Editar usuário' : 'Novo usuário'" size="lg">
        <form id="user-form" wire:submit="save" class="space-y-4">
            <x-input label="Nome *" wire:model="form.name" autocomplete="off" />

            <x-input label="E-mail *" type="email" wire:model="form.email" autocomplete="off" />

            <x-password
                :label="$form->isEditing() ? 'Nova senha' : 'Senha inicial *'"
                :hint="$form->isEditing() ? 'Deixe em branco para manter a senha atual.' : 'Mínimo de 8 caracteres.'"
                wire:model="form.password"
                autocomplete="new-password"
                simple
            />

            <x-select.styled
                label="Perfil *"
                wire:model="form.role"
                :options="$this->roleOptions"
                placeholder="Selecione o perfil"
                required
            />

            <x-toggle label="Ativo" wire:model="form.is_active" />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('userModal', false)" />
            <x-button type="submit" form="user-form" text="Salvar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
