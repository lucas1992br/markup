<?php

namespace App\Livewire\Catalog\Listings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\ListingForm;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Product;
use App\Services\Costs\KitWithoutComponentsException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Listings catalog (`catalog.listings.index`, permission `manage-listings`): paginated `x-table`
 * with account, listing code, platform SKU, variation, product and current price, filterable by
 * account and product and searchable by listing code/platform SKU, plus the create/edit modal
 * (`ListingForm`) and deletion through `x-dialog`.
 *
 * Saving a listing links the already imported pending items that match it (`ListingObserver`);
 * a listing with linked sales cannot be deleted. Every action authorizes `manage-listings`.
 */
#[Title('Anúncios')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Account filter (id); null means every account. */
    public ?int $account = null;

    /** Product filter (id); null means every product. */
    public ?int $product = null;

    /** Whether the create/edit modal is open. */
    public bool $listingModal = false;

    public ListingForm $form;

    /** Message shown when deleting a listing that already has linked sales. */
    public const string HAS_ITEMS_MESSAGE = 'Este anúncio possui vendas vinculadas e não pode ser excluído.';

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-listings');
    }

    /**
     * Open the modal to create a listing, preselecting the filtered account and product.
     */
    public function create(): void
    {
        $this->authorize('manage-listings');

        $this->form->resetForCreation([
            'marketplace_account_id' => $this->account,
            'product_id' => $this->product,
        ]);
        $this->listingModal = true;
    }

    /**
     * Open the modal to edit the given listing.
     */
    public function edit(int $listingId): void
    {
        $this->authorize('manage-listings');

        $this->form->setListing(Listing::query()->findOrFail($listingId));
        $this->listingModal = true;
    }

    /**
     * Create or update the listing, linking the pending items it now matches.
     */
    public function save(): void
    {
        $this->authorize('manage-listings');

        $isEditing = $this->form->isEditing();
        $linkedBefore = $isEditing ? $this->form->listing->orderItems()->count() : 0;

        try {
            $listing = DB::transaction(fn (): Listing => $this->form->save());
        } catch (KitWithoutComponentsException $exception) {
            $this->toastError('Não foi possível vincular as vendas pendentes.', $exception->getMessage());

            return;
        }

        $linkedCount = $listing->orderItems()->count() - $linkedBefore;

        $this->listingModal = false;
        $this->form->resetForCreation();
        unset($this->rows);

        $this->toastSuccess(
            $isEditing ? 'Anúncio atualizado.' : 'Anúncio criado.',
            $linkedCount > 0 ? trans_choice(':count item pendente vinculado.|:count itens pendentes vinculados.', $linkedCount) : null,
        );
    }

    /**
     * Ask for confirmation before deleting the listing; listings with sales are refused upfront.
     */
    public function confirmDelete(int $listingId): void
    {
        $this->authorize('manage-listings');

        $listing = Listing::query()->findOrFail($listingId);

        if ($listing->orderItems()->exists()) {
            $this->toastError(self::HAS_ITEMS_MESSAGE);

            return;
        }

        $this->dialog()
            ->question('Excluir anúncio?', "O anúncio \"{$listing->listing_code}\" será excluído definitivamente.")
            ->confirm('Excluir', 'delete', $listing->id)
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Delete the listing (after the `x-dialog` confirmation) when it has no linked sales.
     */
    public function delete(int $listingId): void
    {
        $this->authorize('manage-listings');

        $listing = Listing::query()->findOrFail($listingId);

        if ($listing->orderItems()->exists()) {
            $this->toastError(self::HAS_ITEMS_MESSAGE);

            return;
        }

        $listing->delete();
        unset($this->rows);

        $this->toastSuccess('Anúncio excluído.');
    }

    /**
     * Go back to the first page whenever a filter changes, ignoring unknown ids.
     */
    public function updated(string $property): void
    {
        if ($property === 'account' && $this->account !== null && ! MarketplaceAccount::query()->whereKey($this->account)->exists()) {
            $this->account = null;
        }

        if ($property === 'product' && $this->product !== null && ! Product::query()->whereKey($this->product)->exists()) {
            $this->product = null;
        }

        if (in_array($property, ['account', 'product'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['listing_code', 'marketplace_sku', 'variation', 'current_price'];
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
            ['index' => 'listing_code', 'label' => 'Código do anúncio'],
            ['index' => 'marketplace_sku', 'label' => 'SKU da plataforma'],
            ['index' => 'variation', 'label' => 'Variação'],
            ['index' => 'product', 'label' => 'Produto', 'sortable' => false],
            ['index' => 'current_price', 'label' => 'Preço atual'],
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
        return array_values(MarketplaceAccount::query()
            ->with('marketplace')
            ->orderBy('store_name')
            ->get()
            ->map(fn (MarketplaceAccount $account): array => [
                'label' => "{$account->marketplace->name} — {$account->store_name}",
                'value' => $account->id,
            ])
            ->all());
    }

    /**
     * Products offered by the filter and the form, searchable by SKU and name ("SKU — Nome").
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function productOptions(): array
    {
        return array_values(Product::query()
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->map(fn (Product $product): array => ['label' => "{$product->sku} — {$product->name}", 'value' => $product->id])
            ->all());
    }

    /**
     * Listings of the current page.
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = Listing::query()
            ->with(['marketplaceAccount.marketplace', 'product'])
            ->when($this->account !== null, fn (Builder $query) => $query->where('marketplace_account_id', $this->account))
            ->when($this->product !== null, fn (Builder $query) => $query->where('product_id', $this->product));

        return $this->paginateTable($query, ['listing_code', 'marketplace_sku']);
    }

    public function render(): View
    {
        return view('livewire.catalog.listings.index');
    }
}
