<?php

namespace App\Livewire\Catalog\Products;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithTableControls;
use App\Livewire\Forms\ProductForm;
use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Costs\ProductCostResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Product catalog (`catalog.products.index`, permission `manage-products`): paginated
 * `x-table` with SKU, name, current cost (computed from the components for kits), packaging,
 * kit and active flags, searchable by SKU/name and filterable by status, plus the
 * create/edit `x-slide` (`ProductForm`) with the cost history, the kit components with the
 * kit cost computed live, and deletion through `x-dialog`.
 *
 * A product with sales, listings or that composes a kit cannot be deleted, only deactivated.
 * Every action authorizes `manage-products` on the server.
 */
#[Title('Produtos')]
class Index extends Component
{
    use InteractsWithToasts, WithTableControls;

    /** Status filter: `active`, `inactive` or empty for both. */
    public string $status = '';

    /** Whether the create/edit slide is open. */
    public bool $productSlide = false;

    public ProductForm $form;

    /** Message shown when deleting a product that already has linked records. */
    public const string HAS_LINKS_MESSAGE = 'Desative o produto em vez de excluir';

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('manage-products');
    }

    /**
     * Open the slide to create a product.
     */
    public function create(): void
    {
        $this->authorize('manage-products');

        $this->form->resetForCreation();
        $this->productSlide = true;
    }

    /**
     * Open the slide to edit the given product.
     */
    public function edit(int $productId): void
    {
        $this->authorize('manage-products');

        $this->form->setProduct(Product::query()->findOrFail($productId));
        $this->productSlide = true;
    }

    /**
     * Create or update the product from the slide.
     */
    public function save(): void
    {
        $this->authorize('manage-products');

        $isEditing = $this->form->isEditing();

        $this->form->save();

        $this->productSlide = false;
        $this->form->resetForCreation();
        unset($this->rows);

        $this->toastSuccess($isEditing ? 'Produto atualizado.' : 'Produto criado.');
    }

    /**
     * Add an empty component row to the kit being edited.
     */
    public function addComponent(): void
    {
        $this->authorize('manage-products');

        $this->form->addComponent();
    }

    /**
     * Remove a component row from the kit being edited.
     */
    public function removeComponent(int $index): void
    {
        $this->authorize('manage-products');

        $this->form->removeComponent($index);
    }

    /**
     * Turn the product back into a simple product, dropping its components (confirmed through
     * `x-dialog` when the kit already had components). Saving the form detaches them.
     */
    public function removeKitComponents(): void
    {
        $this->authorize('manage-products');

        $this->form->is_kit = false;
        $this->form->components = [];
        $this->form->resetErrorBag('components');
    }

    /**
     * React to the kit toggle: unchecking a kit with components keeps it a kit until the user
     * confirms the removal; checking it starts with one empty component row.
     */
    public function updatedFormIsKit(bool $isKit): void
    {
        if ($isKit) {
            if ($this->form->components === []) {
                $this->form->addComponent();
            }

            return;
        }

        if ($this->form->components === []) {
            return;
        }

        $this->form->is_kit = true;

        $this->dialog()
            ->question('Deixar de ser kit?', 'Os componentes do kit serão removidos ao salvar o produto.')
            ->confirm('Remover componentes', 'removeKitComponents')
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Ask for confirmation before deleting the product; products with links are refused upfront.
     */
    public function confirmDelete(int $productId): void
    {
        $this->authorize('manage-products');

        $product = Product::query()->findOrFail($productId);

        if ($this->hasLinks($product)) {
            $this->toastError(self::HAS_LINKS_MESSAGE);

            return;
        }

        $this->dialog()
            ->question('Excluir produto?', "O produto \"{$product->sku}\" será excluído definitivamente.")
            ->confirm('Excluir', 'delete', $product->id)
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Delete the product (after the `x-dialog` confirmation) when it has no linked records.
     */
    public function delete(int $productId): void
    {
        $this->authorize('manage-products');

        $product = Product::query()->findOrFail($productId);

        if ($this->hasLinks($product)) {
            $this->toastError(self::HAS_LINKS_MESSAGE);

            return;
        }

        $product->delete();
        unset($this->rows);

        $this->toastSuccess('Produto excluído.');
    }

    /**
     * Whether the product already has sales or listings, or is a component of a kit.
     */
    protected function hasLinks(Product $product): bool
    {
        return $product->orderItems()->exists()
            || $product->listings()->exists()
            || $product->kits()->exists();
    }

    /**
     * Go back to the first page whenever the filter changes, ignoring unknown statuses.
     */
    public function updated(string $property): void
    {
        if ($property !== 'status') {
            return;
        }

        if (! in_array($this->status, ['active', 'inactive'], true)) {
            $this->status = '';
        }

        $this->resetPage();
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['sku', 'name', 'packaging_cost', 'is_kit', 'is_active'];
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
            ['index' => 'sku', 'label' => 'SKU'],
            ['index' => 'name', 'label' => 'Nome'],
            ['index' => 'replacement_cost', 'label' => 'Custo atual', 'sortable' => false],
            ['index' => 'packaging_cost', 'label' => 'Embalagem'],
            ['index' => 'is_kit', 'label' => 'Kit'],
            ['index' => 'is_active', 'label' => 'Ativo'],
            ['index' => 'action', 'label' => ''],
        ];
    }

    /**
     * Options of the status filter.
     *
     * @return list<array{label: string, value: string}>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return [
            ['label' => 'Ativos', 'value' => 'active'],
            ['label' => 'Inativos', 'value' => 'inactive'],
        ];
    }

    /**
     * Current cost shown in the list (computed from the components for kits);
     * null for a kit that still has no components.
     */
    public function currentCost(Product $product): ?string
    {
        try {
            return app(ProductCostResolver::class)->currentCost($product);
        } catch (KitWithoutComponentsException) {
            return null;
        }
    }

    /**
     * Products that can compose a kit: simple products other than the one being edited.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function componentOptions(): array
    {
        return array_values(Product::query()
            ->where('is_kit', false)
            ->when($this->form->isEditing(), fn (Builder $query) => $query->whereKeyNot($this->form->product->id))
            ->orderBy('sku')
            ->get(['id', 'sku', 'name'])
            ->map(fn (Product $product): array => ['label' => "{$product->sku} — {$product->name}", 'value' => $product->id])
            ->all());
    }

    /**
     * Live cost of the kit being edited: Σ current cost of each component × quantity.
     */
    #[Computed]
    public function kitCost(): string
    {
        return app(ProductCostResolver::class)->currentCostOfComponents($this->form->componentQuantities());
    }

    /**
     * Cost history of the product being edited, most recent first.
     *
     * @return Collection<int, ProductCost>
     */
    #[Computed]
    public function costHistory(): Collection
    {
        if (! $this->form->isEditing()) {
            return new Collection;
        }

        return $this->form->product->costs()->orderByDesc('effective_from')->get();
    }

    /**
     * Products of the current page, with the kit components eager loaded.
     *
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $query = Product::query()
            ->with('components')
            ->when($this->status !== '', fn (Builder $query) => $query->where('is_active', $this->status === 'active'));

        return $this->paginateTable($query, ['sku', 'name']);
    }

    public function render(): View
    {
        return view('livewire.catalog.products.index');
    }
}
