<?php

namespace App\Livewire\Imports;

use App\Actions\Imports\StartOrderImport;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\ImportForm;
use App\Models\Import;
use App\Models\MarketplaceAccount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Orders imports (`imports.index`, permission `manage-imports`): the "Nova importação" modal
 * (active account + `.xlsx` through `x-upload`) and the `x-table` of imports with account, file,
 * user, status badge, row counters and processing dates.
 *
 * The page polls every 5 seconds only while some import is still `pendente`/`processando`.
 */
#[Title('Importações')]
class Index extends Component
{
    use InteractsWithToasts, WithFileUploads, WithTableControls;

    /** Whether the upload modal is open. */
    public bool $importModal = false;

    public ImportForm $form;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-imports');
    }

    /**
     * Open the modal to upload a spreadsheet.
     */
    public function create(): void
    {
        $this->authorize('manage-imports');

        $this->form->resetForCreation();
        $this->importModal = true;
    }

    /**
     * Validate the upload and queue the import.
     */
    public function save(StartOrderImport $startOrderImport): void
    {
        $this->authorize('manage-imports');

        $this->form->submit(Auth::user(), $startOrderImport);

        $this->importModal = false;
        $this->form->resetForCreation();
        $this->resetPage();
        unset($this->rows, $this->hasRunningImports);

        $this->toastSuccess('Importação enfileirada');
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['created_at', 'original_filename', 'started_at', 'finished_at'];
    }

    /**
     * Most recent imports first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'created_at', 'direction' => 'desc'];
    }

    /**
     * Whether any import is still pending or being processed (turns the poll on).
     */
    #[Computed]
    public function hasRunningImports(): bool
    {
        return Import::query()->running()->exists();
    }

    /**
     * Table headers.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'account', 'label' => 'Conta', 'sortable' => false],
            ['index' => 'original_filename', 'label' => 'Arquivo'],
            ['index' => 'user', 'label' => 'Usuário', 'sortable' => false],
            ['index' => 'status', 'label' => 'Status', 'sortable' => false],
            ['index' => 'rows', 'label' => 'Linhas (total / ok / erro)', 'sortable' => false],
            ['index' => 'started_at', 'label' => 'Início'],
            ['index' => 'finished_at', 'label' => 'Fim'],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * Active accounts offered in the upload modal.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function accountOptions(): array
    {
        return array_values(MarketplaceAccount::query()
            ->active()
            ->with('marketplace')
            ->orderBy('store_name')
            ->get()
            ->map(fn (MarketplaceAccount $account): array => [
                'label' => "{$account->store_name} ({$account->marketplace->name})",
                'value' => $account->id,
            ])
            ->all());
    }

    /**
     * Imports of the current page.
     *
     * @return LengthAwarePaginator<int, Import>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = Import::query()->with(['marketplaceAccount.marketplace', 'user', 'importStatus']);

        return $this->paginateTable($query, ['original_filename']);
    }

    public function render(): View
    {
        return view('livewire.imports.index');
    }
}
