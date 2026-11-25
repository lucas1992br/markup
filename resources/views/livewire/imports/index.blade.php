<div @if ($this->hasRunningImports) wire:poll.5s data-test="imports-poll" @endif>
    <x-page-header title="Importações" subtitle="Relatórios xlsx de pedidos enviados por conta.">
        <x-button icon="arrow-up-tray" text="Nova importação" wire:click="create" data-test="create-import" />
    </x-page-header>

    <x-card>
        <x-table
            :headers="$this->headers"
            :rows="$this->rows"
            :sort="$sort"
            :filter="$this->tableFilter()"
            paginate
            loading
        >
            @interact('column_account', $row)
                <div class="font-medium">{{ $row->marketplaceAccount->store_name }}</div>
                <div class="text-xs text-gray-500 dark:text-dark-300">{{ $row->marketplaceAccount->marketplace->name }}</div>
            @endinteract

            @interact('column_user', $row)
                {{ $row->user->name }}
            @endinteract

            @interact('column_status', $row)
                <x-import-status-badge :status="$row->importStatus" />
            @endinteract

            @interact('column_rows', $row)
                <span class="whitespace-nowrap">
                    {{ $row->total_rows }} /
                    <span class="text-green-600">{{ $row->ok_rows }}</span> /
                    <span @class(['text-red-600' => $row->error_rows > 0])>{{ $row->error_rows }}</span>
                </span>
            @endinteract

            @interact('column_started_at', $row)
                {{ $row->started_at?->format('d/m/Y H:i') ?? '—' }}
            @endinteract

            @interact('column_finished_at', $row)
                {{ $row->finished_at?->format('d/m/Y H:i') ?? '—' }}
            @endinteract

            @interact('column_action', $row)
                <div class="flex justify-end">
                    <x-button.circle
                        icon="eye"
                        color="secondary"
                        flat
                        sm
                        :href="route('imports.show', $row)"
                        wire:navigate
                        title="Detalhes"
                        data-test="show-import-{{ $row->id }}"
                    />
                </div>
            @endinteract
        </x-table>
    </x-card>

    <x-modal wire="importModal" title="Nova importação" size="lg">
        <form id="import-form" wire:submit="save" class="space-y-4">
            <x-select.styled
                label="Conta *"
                wire:model="form.marketplace_account_id"
                :options="$this->accountOptions"
                placeholder="Selecione a conta"
                searchable
                required
            />

            <x-upload
                label="Planilha (.xlsx) *"
                wire:model="form.file"
                accept=".xlsx"
                tip="Arraste o relatório de pedidos ou clique para selecionar (máx. 20 MB)."
            />
        </form>

        <x-slot:footer>
            <x-button color="secondary" flat text="Cancelar" wire:click="$set('importModal', false)" />
            <x-button type="submit" form="import-form" text="Enviar" loading="save" />
        </x-slot:footer>
    </x-modal>
</div>
