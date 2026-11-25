<?php

namespace App\Livewire\Catalog\Fees;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\FeeForm;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Marketplace fees per store account (`catalog.fees.index`, permission `manage-fees`):
 * full history in an `x-table`, filterable by account, with the fee currently in force of
 * each account highlighted, plus the create/edit modal (`FeeForm`) and deletion through `x-dialog`.
 *
 * Fees are informative only — they never feed the contribution margin, which always uses
 * the real amounts imported from the marketplace.
 */
#[Title('Taxas')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Account filter (id); null means every account. */
    public ?int $account = null;

    /** Whether the create/edit modal is open. */
    public bool $feeModal = false;

    public FeeForm $form;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-fees');
    }

    /**
     * Open the modal to create a fee, preselecting the filtered account.
     */
    public function create(): void
    {
        $this->authorize('manage-fees');

        $this->form->resetForCreation($this->account);
        $this->feeModal = true;
    }

    /**
     * Open the modal to edit the given fee.
     */
    public function edit(int $feeId): void
    {
        $this->authorize('manage-fees');

        $this->form->setFee(MarketplaceFee::query()->findOrFail($feeId));
        $this->feeModal = true;
    }

    /**
     * Create or update the fee from the modal.
     */
    public function save(): void
    {
        $this->authorize('manage-fees');

        $isEditing = $this->form->isEditing();

        $this->form->save();

        $this->feeModal = false;
        $this->form->resetForCreation($this->account);
        unset($this->rows, $this->currentEffectiveDates);

        $this->toastSuccess($isEditing ? 'Taxa atualizada.' : 'Taxa cadastrada.');
    }

    /**
     * Ask for confirmation before deleting the fee.
     */
    public function confirmDelete(int $feeId): void
    {
        $this->authorize('manage-fees');

        $fee = MarketplaceFee::query()->findOrFail($feeId);

        $this->dialog()
            ->question('Excluir taxa?', "A taxa vigente desde {$fee->effective_from->format('d/m/Y')} será excluída definitivamente.")
            ->confirm('Excluir', 'delete', $fee->id)
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Delete the fee after the `x-dialog` confirmation.
     */
    public function delete(int $feeId): void
    {
        $this->authorize('manage-fees');

        MarketplaceFee::query()->findOrFail($feeId)->delete();
        unset($this->rows, $this->currentEffectiveDates);

        $this->toastSuccess('Taxa excluída.');
    }

    /**
     * Go back to the first page whenever the filter changes, ignoring unknown accounts.
     */
    public function updated(string $property): void
    {
        if ($property !== 'account') {
            return;
        }

        if ($this->account !== null && ! MarketplaceAccount::query()->whereKey($this->account)->exists()) {
            $this->account = null;
        }

        $this->resetPage();
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['effective_from'];
    }

    /**
     * Most recent fees first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'effective_from', 'direction' => 'desc'];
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
            ['index' => 'effective_from', 'label' => 'Vigente desde'],
            ['index' => 'commission_rate', 'label' => 'Comissão', 'sortable' => false],
            ['index' => 'fixed_fee', 'label' => 'Tarifa fixa', 'sortable' => false],
            ['index' => 'average_shipping', 'label' => 'Frete médio', 'sortable' => false],
            ['index' => 'status', 'label' => 'Situação', 'sortable' => false],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * Store accounts offered by the filter and the form ("Marketplace — Loja").
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function accountOptions(): array
    {
        return MarketplaceAccount::query()
            ->with('marketplace')
            ->orderBy('store_name')
            ->get()
            ->map(fn (MarketplaceAccount $account): array => [
                'label' => "{$account->marketplace->name} — {$account->store_name}",
                'value' => $account->id,
            ])
            ->values()
            ->all();
    }

    /**
     * `effective_from` (Y-m-d) of the fee in force today, keyed by account id.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function currentEffectiveDates(): array
    {
        return MarketplaceFee::query()
            ->whereDate('effective_from', '<=', today()->toDateString())
            ->groupBy('marketplace_account_id')
            ->selectRaw('marketplace_account_id, max(effective_from) as current_effective_from')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (int) $row->marketplace_account_id => substr((string) $row->current_effective_from, 0, 10),
            ])
            ->all();
    }

    /**
     * Whether the fee is the one in force today for its account.
     */
    public function isCurrent(MarketplaceFee $fee): bool
    {
        return ($this->currentEffectiveDates[$fee->marketplace_account_id] ?? null) === $fee->effective_from->toDateString();
    }

    /**
     * Fees of the current page.
     *
     * @return LengthAwarePaginator<int, MarketplaceFee>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = MarketplaceFee::query()
            ->with('marketplaceAccount.marketplace')
            ->when($this->account !== null, fn (Builder $query) => $query->where('marketplace_account_id', $this->account))
            ->orderBy('marketplace_account_id');

        return $this->applySorting($query)
            ->paginate($this->quantity)
            ->withQueryString();
    }

    public function render(): View
    {
        return view('livewire.catalog.fees.index');
    }
}
