<?php

namespace App\Livewire\Catalog\Accounts;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\AccountForm;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Marketplace store accounts (`catalog.accounts.index`, permission `manage-accounts`):
 * paginated `x-table` with search by store name and a filter by marketplace, the create/edit
 * modal (`AccountForm`) and deletion confirmed through `x-dialog`.
 *
 * The three marketplaces are seeded and fixed; only their accounts are managed here.
 * An account with orders, imports, listings or fees cannot be deleted, only deactivated.
 * Every action authorizes `manage-accounts` on the server.
 *
 * @property-read list<array{label: string, value: string}> $marketplaceOptions
 */
#[Title('Contas')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Marketplace filter (slug); empty means every marketplace. */
    public string $marketplace = '';

    /** Whether the create/edit modal is open. */
    public bool $accountModal = false;

    public AccountForm $form;

    /** Message shown when deleting an account that already has linked records. */
    public const string HAS_LINKS_MESSAGE = 'Desative a conta em vez de excluir';

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-accounts');
    }

    /**
     * Open the modal to create an account.
     */
    public function create(): void
    {
        $this->authorize('manage-accounts');

        $this->form->resetForCreation();
        $this->accountModal = true;
    }

    /**
     * Open the modal to edit the given account.
     */
    public function edit(int $accountId): void
    {
        $this->authorize('manage-accounts');

        $this->form->setAccount(MarketplaceAccount::query()->findOrFail($accountId));
        $this->accountModal = true;
    }

    /**
     * Create or update the account from the modal.
     */
    public function save(): void
    {
        $this->authorize('manage-accounts');

        $isEditing = $this->form->isEditing();

        $this->form->save();

        $this->accountModal = false;
        $this->form->resetForCreation();
        unset($this->rows);

        $this->toastSuccess($isEditing ? 'Conta atualizada.' : 'Conta criada.');
    }

    /**
     * Ask for confirmation before deleting the account; accounts with links are refused upfront.
     */
    public function confirmDelete(int $accountId): void
    {
        $this->authorize('manage-accounts');

        $account = MarketplaceAccount::query()->findOrFail($accountId);

        if ($this->hasLinks($account)) {
            $this->toastError(self::HAS_LINKS_MESSAGE);

            return;
        }

        $this->dialog()
            ->question('Excluir conta?', "A conta \"{$account->store_name}\" será excluída definitivamente.")
            ->confirm('Excluir', 'delete', $account->id)
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Delete the account (after the `x-dialog` confirmation) when it has no linked records.
     */
    public function delete(int $accountId): void
    {
        $this->authorize('manage-accounts');

        $account = MarketplaceAccount::query()->findOrFail($accountId);

        if ($this->hasLinks($account)) {
            $this->toastError(self::HAS_LINKS_MESSAGE);

            return;
        }

        $account->delete();
        unset($this->rows);

        $this->toastSuccess('Conta excluída.');
    }

    /**
     * Whether the account already has orders, imports, listings or fees.
     */
    protected function hasLinks(MarketplaceAccount $account): bool
    {
        return $account->orders()->exists()
            || $account->imports()->exists()
            || $account->listings()->exists()
            || $account->fees()->exists();
    }

    /**
     * Go back to the first page whenever the filter changes, ignoring unknown marketplaces.
     */
    public function updated(string $property): void
    {
        if ($property !== 'marketplace') {
            return;
        }

        if (! in_array($this->marketplace, array_column($this->marketplaceOptions, 'value'), true)) {
            $this->marketplace = '';
        }

        $this->resetPage();
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['store_name', 'is_active'];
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
            ['index' => 'marketplace', 'label' => 'Marketplace', 'sortable' => false],
            ['index' => 'store_name', 'label' => 'Nome da loja'],
            ['index' => 'is_active', 'label' => 'Ativo'],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * The fixed (seeded) marketplaces, used by the filter.
     *
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function marketplaceOptions(): array
    {
        return array_values(Marketplace::query()
            ->orderBy('name')
            ->get(['name', 'slug'])
            ->map(fn (Marketplace $marketplace): array => ['label' => $marketplace->name, 'value' => $marketplace->slug])
            ->all());
    }

    /**
     * Marketplace options of the form, keyed by id.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function marketplaceIdOptions(): array
    {
        return array_values(Marketplace::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Marketplace $marketplace): array => ['label' => $marketplace->name, 'value' => $marketplace->id])
            ->all());
    }

    /**
     * Accounts of the current page.
     *
     * @return LengthAwarePaginator<int, MarketplaceAccount>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = MarketplaceAccount::query()
            ->with('marketplace')
            ->when($this->marketplace !== '', fn (Builder $query) => $query->whereRelation('marketplace', 'slug', $this->marketplace));

        return $this->paginateTable($query, ['store_name']);
    }

    public function render(): View
    {
        return view('livewire.catalog.accounts.index');
    }
}
