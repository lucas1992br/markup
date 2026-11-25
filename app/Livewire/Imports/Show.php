<?php

namespace App\Livewire\Imports;

use App\Actions\Imports\ReprocessImport;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Import;
use App\Models\ImportError;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Import detail (`imports.show`, permission `manage-imports`): summary, `failure_message`,
 * the rejected rows paginated 25 per page (row number, message and expandable row data) and
 * the "Reprocessar" action confirmed through `x-dialog`.
 *
 * Reprocessing is only allowed once the import reached a final status; it is refused while
 * the import is `pendente`/`processando`. The page polls every 5 seconds until then.
 *
 * @property-read bool $canReprocess
 * @property-read LengthAwarePaginator<int, ImportError> $importErrors
 */
#[Title('Detalhes da importação')]
class Show extends Component
{
    use InteractsWithToasts, WithPagination;

    public const int ERRORS_PER_PAGE = 25;

    #[Locked]
    public Import $import;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(Import $import): void
    {
        $this->authorize('manage-imports');

        $this->import = $import;
    }

    /**
     * Whether the import can be reprocessed now (only after it reached a final status).
     */
    #[Computed]
    public function canReprocess(): bool
    {
        return $this->import->importStatus->is_final;
    }

    /**
     * Ask for confirmation before reprocessing the import.
     */
    public function confirmReprocess(): void
    {
        $this->authorize('manage-imports');
        $this->refreshImport();

        if (! $this->canReprocess) {
            $this->toastError('A importação ainda está em andamento.');

            return;
        }

        $this->dialog()
            ->question('Reprocessar importação?', "O arquivo \"{$this->import->original_filename}\" será processado novamente. Os erros atuais serão descartados e os pedidos, atualizados sem duplicação.")
            ->confirm('Reprocessar', 'reprocess')
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Reprocess the stored spreadsheet (after the `x-dialog` confirmation).
     */
    public function reprocess(ReprocessImport $reprocessImport): void
    {
        $this->authorize('manage-imports');
        $this->refreshImport();

        if (! $this->canReprocess) {
            $this->toastError('A importação ainda está em andamento.');

            return;
        }

        try {
            $reprocessImport->handle($this->import);
        } catch (ValidationException $exception) {
            $this->toastError('Não foi possível reprocessar.', $exception->getMessage());

            return;
        }

        $this->refreshImport();
        $this->resetPage();

        $this->toastSuccess('Importação enfileirada');
    }

    /**
     * Reload the import and forget the computed values derived from it.
     */
    protected function refreshImport(): void
    {
        $this->import->refresh()->load(['importStatus', 'marketplaceAccount.marketplace', 'user']);

        unset($this->canReprocess, $this->importErrors);
    }

    /**
     * Table headers of the rejected rows.
     *
     * @return list<array{index: string, label: string}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'row_number', 'label' => 'Linha'],
            ['index' => 'message', 'label' => 'Mensagem'],
            ['index' => 'row_data', 'label' => 'Dados da linha'],
        ];
    }

    /**
     * Rejected rows of the current page, in spreadsheet order.
     *
     * @return LengthAwarePaginator<int, ImportError>
     */
    #[Computed]
    public function importErrors(): LengthAwarePaginator
    {
        return $this->import->errors()
            ->orderBy('row_number')
            ->orderBy('id')
            ->paginate(self::ERRORS_PER_PAGE);
    }

    public function render(): View
    {
        $this->import->loadMissing(['importStatus', 'marketplaceAccount.marketplace', 'user']);

        return view('livewire.imports.show');
    }
}
