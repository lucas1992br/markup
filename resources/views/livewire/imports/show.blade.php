<div @unless ($this->canReprocess) wire:poll.5s @endunless>
    <x-page-header :title="'Importação #'.$import->id" :subtitle="$import->original_filename">
        <x-button
            color="secondary"
            flat
            icon="arrow-left"
            text="Voltar"
            :href="route('imports.index')"
            wire:navigate
        />
        <x-button
            icon="arrow-path"
            text="Reprocessar"
            wire:click="confirmReprocess"
            :disabled="! $this->canReprocess"
            title="{{ $this->canReprocess ? 'Processar o arquivo novamente' : 'Aguarde o fim do processamento' }}"
            data-test="reprocess-import"
        />
    </x-page-header>

    <x-card class="mb-6">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Conta</dt>
                <dd class="font-medium">{{ $import->marketplaceAccount->store_name }} ({{ $import->marketplaceAccount->marketplace->name }})</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Status</dt>
                <dd><x-import-status-badge :status="$import->importStatus" /></dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Enviada por</dt>
                <dd class="font-medium">{{ $import->user->name }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Linhas (total / ok / erro)</dt>
                <dd class="font-medium" data-test="import-rows">{{ $import->total_rows }} / {{ $import->ok_rows }} / {{ $import->error_rows }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Enviada em</dt>
                <dd class="font-medium">{{ $import->created_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Início</dt>
                <dd class="font-medium">{{ $import->started_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-dark-300">Fim</dt>
                <dd class="font-medium">{{ $import->finished_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
        </dl>

        @if ($import->failure_message)
            <x-alert color="red" title="Falha no processamento" class="mt-4" data-test="failure-message">
                {{ $import->failure_message }}
            </x-alert>
        @endif
    </x-card>

    <x-card header="Linhas com erro">
        <x-table :headers="$this->headers" :rows="$this->importErrors" paginate loading>
            @interact('column_row_data', $row)
                @if ($row->row_data)
                    <div x-data="{ open: false }">
                        <x-button.circle
                            icon="chevron-down"
                            color="secondary"
                            flat
                            sm
                            x-on:click="open = ! open"
                            title="Ver dados da linha"
                        />
                        <pre x-show="open" x-cloak class="mt-2 max-w-xl overflow-x-auto rounded bg-gray-50 p-2 text-xs dark:bg-dark-800">{{ json_encode($row->row_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </div>
                @else
                    —
                @endif
            @endinteract
        </x-table>
    </x-card>
</div>
