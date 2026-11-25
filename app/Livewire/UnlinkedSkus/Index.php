<?php

namespace App\Livewire\UnlinkedSkus;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\ProductForm;
use App\Models\MarketplaceAccount;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Catalog\UnlinkedSkuGroups;
use App\Services\Costs\KitWithoutComponentsException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use stdClass;

/**
 * Pending SKUs (`unlinked-skus.index`, permission `link-skus`): order items without a product,
 * grouped by account + listing code + platform SKU + variation with the item count and the
 * pending gross amount, filterable by account and searchable by code/platform SKU (US-4.1).
 *
 * "Vincular" links the group to an existing product; "Criar produto e vincular" (only with
 * `manage-products`) creates the product first. Both create the account listing, whose observer
 * links every pending item of the group with its cost snapshot and contribution margin.
 */
#[Title('SKUs não vinculados')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Account filter (id); null means every account. */
    public ?int $account = null;

    /**
     * Group being linked: account, listing code, platform SKU and variation.
     *
     * @var array{marketplace_account_id: int, external_listing_code: string, external_sku: string|null, external_variation: string}|null
     */
    #[Locked]
    public ?array $group = null;

    /** Product chosen in the "Vincular" modal. */
    public ?int $productId = null;

    /** Whether the "Vincular" modal is open. */
    public bool $linkModal = false;

    /** Whether the "Criar produto e vincular" modal is open. */
    public bool $productModal = false;

    public ProductForm $productForm;

    /** @var Collection<int, MarketplaceAccount>|null */
    private ?Collection $accountsById = null;

    /** Message shown when the chosen group has no pending item anymore. */
    public const string GROUP_GONE_MESSAGE = 'Este grupo não possui mais itens pendentes.';

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('link-skus');
    }

    /**
     * Open the modal to link the group to an existing product.
     */
    public function openLink(string $groupKey): void
    {
        $this->authorize('link-skus');

        if (! $this->selectGroup($groupKey)) {
            return;
        }

        $this->resetErrorBag();
        $this->productId = null;
        $this->linkModal = true;
    }

    /**
     * Link the selected group to the chosen existing product.
     */
    public function link(): void
    {
        $this->authorize('link-skus');

        $this->validate(
            ['productId' => ['required', 'integer', Rule::exists(Product::class, 'id')]],
            attributes: ['productId' => 'produto'],
        );

        if ($this->group === null) {
            return;
        }

        if ($this->linkGroup(fn (): int => $this->productId)) {
            $this->linkModal = false;
        }
    }

    /**
     * Open the modal to create a product for the group, prefilled with the platform SKU and with
     * the cost in force since the first pending sale.
     */
    public function openCreateProduct(string $groupKey): void
    {
        $this->authorize('manage-products');
        $this->authorize('link-skus');

        if (! $this->selectGroup($groupKey)) {
            return;
        }

        $this->productForm->resetForCreation();
        $this->productForm->sku = $this->group['external_sku'] ?? $this->group['external_listing_code'];
        $this->productForm->cost_effective_from = $this->firstPendingSaleDate() ?? today()->toDateString();
        $this->productModal = true;
    }

    /**
     * Create the product and link the selected group to it, atomically.
     */
    public function createProductAndLink(): void
    {
        $this->authorize('manage-products');
        $this->authorize('link-skus');

        if ($this->group === null) {
            return;
        }

        $this->productForm->is_kit = false;

        if ($this->linkGroup(fn (): int => $this->productForm->save()->id)) {
            $this->productModal = false;
        }
    }

    /**
     * Go back to the first page whenever the account filter changes, ignoring unknown accounts.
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
     * Opaque key identifying a group in the actions of the table.
     */
    public function groupKey(stdClass $row): string
    {
        return base64_encode((string) json_encode([
            (int) $row->marketplace_account_id,
            (string) $row->external_listing_code,
            $row->external_sku === null ? null : (string) $row->external_sku,
            (string) $row->external_variation,
        ]));
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['gross_total', 'items_count', 'external_listing_code', 'external_sku'];
    }

    /**
     * Largest pending amounts first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'gross_total', 'direction' => 'desc'];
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
            ['index' => 'external_listing_code', 'label' => 'Código do anúncio'],
            ['index' => 'external_sku', 'label' => 'SKU da plataforma'],
            ['index' => 'external_variation', 'label' => 'Variação', 'sortable' => false],
            ['index' => 'items_count', 'label' => 'Itens'],
            ['index' => 'gross_total', 'label' => 'Valor bruto pendente'],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * Store accounts offered by the filter ("Marketplace — Loja").
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function accountOptions(): array
    {
        return array_values($this->accountsById()
            ->sortBy('store_name')
            ->map(fn (MarketplaceAccount $account): array => ['label' => $this->accountLabel($account), 'value' => $account->id])
            ->all());
    }

    /**
     * Every store account keyed by id, with its marketplace (memoized for the current request).
     *
     * @return Collection<int, MarketplaceAccount>
     */
    private function accountsById(): Collection
    {
        return $this->accountsById ??= MarketplaceAccount::query()->with('marketplace')->get()->keyBy('id');
    }

    /**
     * "Marketplace — Loja" label of the account of a group row.
     */
    public function accountLabel(MarketplaceAccount|int $account): string
    {
        $account = $account instanceof MarketplaceAccount ? $account : $this->accountsById()->get($account);

        return $account === null ? '—' : "{$account->marketplace->name} — {$account->store_name}";
    }

    /**
     * Products offered by the "Vincular" modal, searchable by SKU and name ("SKU — Nome").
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
     * Pending groups of the current page.
     *
     * @return LengthAwarePaginator<int, stdClass>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = app(UnlinkedSkuGroups::class)->query()
            ->when($this->account !== null, fn (Builder $query) => $query->where('orders.marketplace_account_id', $this->account));

        return $this->applySorting($this->applySearch($query, ['order_items.external_listing_code', 'order_items.external_sku']))
            ->toBase()
            ->paginate($this->quantity)
            ->withQueryString();
    }

    /**
     * Decode the group key and keep it when the group still has pending items.
     */
    private function selectGroup(string $groupKey): bool
    {
        $decoded = json_decode((string) base64_decode($groupKey, true), true);

        if (! is_array($decoded) || count($decoded) !== 4
            || ! is_int($decoded[0]) || ! is_string($decoded[1]) || ! (is_string($decoded[2]) || $decoded[2] === null) || ! is_string($decoded[3])) {
            $this->toastError(self::GROUP_GONE_MESSAGE);

            return false;
        }

        $this->group = [
            'marketplace_account_id' => $decoded[0],
            'external_listing_code' => $decoded[1],
            'external_sku' => $decoded[2],
            'external_variation' => $decoded[3],
        ];

        if (! $this->pendingItems()->exists()) {
            $this->group = null;
            unset($this->rows);
            $this->toastError(self::GROUP_GONE_MESSAGE);

            return false;
        }

        return true;
    }

    /**
     * Pending items of the selected group.
     *
     * @return Builder<OrderItem>
     */
    private function pendingItems(): Builder
    {
        return app(UnlinkedSkuGroups::class)->itemsOf(
            $this->group['marketplace_account_id'],
            $this->group['external_listing_code'],
            $this->group['external_sku'],
            $this->group['external_variation'],
        );
    }

    /**
     * Sale date (Y-m-d) of the oldest pending item of the selected group.
     */
    private function firstPendingSaleDate(): ?string
    {
        $date = $this->pendingItems()->join('orders', 'orders.id', '=', 'order_items.order_id')->min('orders.sold_at');

        return $date === null ? null : substr((string) $date, 0, 10);
    }

    /**
     * Link the selected group to the product resolved by the callback, in one transaction, and
     * report how many items were linked. Returns whether the group was linked.
     *
     * @param  callable(): int  $resolveProductId
     */
    private function linkGroup(callable $resolveProductId): bool
    {
        try {
            $linked = DB::transaction(fn (): int => app(UnlinkedSkuGroups::class)->link(
                $resolveProductId(),
                $this->group['marketplace_account_id'],
                $this->group['external_listing_code'],
                $this->group['external_sku'],
                $this->group['external_variation'],
            ));
        } catch (KitWithoutComponentsException $exception) {
            $this->toastError('Não foi possível vincular os itens.', $exception->getMessage());

            return false;
        }

        $this->group = null;
        $this->productId = null;
        unset($this->rows);

        $this->toastSuccess(trans_choice(':count item vinculado.|:count itens vinculados.', $linked));

        return true;
    }

    public function render(): View
    {
        return view('livewire.unlinked-skus.index');
    }
}
