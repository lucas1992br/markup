<?php

namespace App\Livewire\Forms;

use App\Models\Product;
use App\Services\Costs\ProductCostUpdater;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of a product: unique SKU, name, replacement cost with its "effective
 * since" date (today by default), packaging cost, active flag and, for kits, the components
 * (product + integer quantity ≥ 1).
 *
 * A kit cannot contain itself, another kit or the same product twice, and needs at least one
 * component; its cost is always computed from the components, so it has no cost history of
 * its own. A product that already composes a kit cannot become a kit.
 *
 * Costs are money (≥ 0, up to 2 decimal places). A new product gets its first cost history
 * row, and changing the cost of an existing one records a new row — both through
 * `ProductCostUpdater`, never by writing `replacement_cost` directly.
 */
class ProductForm extends Form
{
    /** Product being edited; null while creating. */
    public ?Product $product = null;

    public string $sku = '';

    public string $name = '';

    /** Replacement cost as typed by the user ("12,50" or "12.50"). */
    public string $replacement_cost = '0';

    /** Date (Y-m-d) from which the replacement cost applies. */
    public ?string $cost_effective_from = null;

    public string $packaging_cost = '0';

    public bool $is_active = true;

    public bool $is_kit = false;

    /**
     * Components of the kit.
     *
     * @var list<array{product_id: int|string|null, quantity: int|string|null}>
     */
    public array $components = [];

    /**
     * Fill the form with an existing product for editing.
     */
    public function setProduct(Product $product): void
    {
        $this->resetErrorBag();

        $this->product = $product;
        $this->sku = $product->sku;
        $this->name = $product->name;
        $this->replacement_cost = $product->replacement_cost;
        $this->cost_effective_from = today()->toDateString();
        $this->packaging_cost = $product->packaging_cost;
        $this->is_active = $product->is_active;
        $this->is_kit = $product->is_kit;
        $this->components = array_values($product->components()
            ->orderBy('product_components.id')
            ->get()
            ->map(fn (Product $component): array => [
                'product_id' => $component->id,
                'quantity' => (int) $component->pivot?->quantity,
            ])
            ->all());
    }

    /**
     * Clear the form for a new product.
     */
    public function resetForCreation(): void
    {
        $this->resetErrorBag();
        $this->reset();

        $this->cost_effective_from = today()->toDateString();
    }

    /**
     * Whether the form edits an existing product.
     */
    public function isEditing(): bool
    {
        return $this->product !== null;
    }

    /**
     * Append an empty component row.
     */
    public function addComponent(): void
    {
        $this->components[] = ['product_id' => null, 'quantity' => 1];
    }

    /**
     * Remove the component row at the given position.
     */
    public function removeComponent(int $index): void
    {
        $this->components = array_values(array_filter(
            $this->components,
            fn (int $position): bool => $position !== $index,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * Quantities of the filled component rows keyed by product id (for the live cost preview).
     *
     * @return array<int, int>
     */
    public function componentQuantities(): array
    {
        $quantities = [];

        foreach ($this->components as $component) {
            $productId = filter_var($component['product_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($component['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($productId === false || $quantity === false || $quantity < 1) {
                continue;
            }

            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }

        return $quantities;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:255', Rule::unique(Product::class, 'sku')->ignore($this->product?->id)],
            'name' => ['required', 'string', 'max:255'],
            'replacement_cost' => ['exclude_if:is_kit,true', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'cost_effective_from' => ['exclude_if:is_kit,true', 'required', 'date_format:Y-m-d'],
            'packaging_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'is_active' => ['boolean'],
            'is_kit' => [
                'boolean',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value && $this->product?->kits()->exists()) {
                        $fail('Este produto é componente de um kit e não pode virar kit.');
                    }
                },
            ],
            'components' => ['exclude_unless:is_kit,true', 'required', 'array', 'min:1'],
            'components.*.product_id' => [
                'exclude_unless:is_kit,true',
                'bail',
                'required',
                'integer',
                'distinct',
                Rule::notIn(array_filter([$this->product?->id])),
                Rule::exists(Product::class, 'id')->where('is_kit', false),
            ],
            'components.*.quantity' => ['exclude_unless:is_kit,true', 'required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'sku.unique' => 'Já existe um produto com este SKU.',
            'components.required' => 'Adicione ao menos um componente ao kit.',
            'components.min' => 'Adicione ao menos um componente ao kit.',
            'components.*.product_id.required' => 'Selecione o produto do componente.',
            'components.*.product_id.distinct' => 'Componente repetido no kit.',
            'components.*.product_id.not_in' => 'O kit não pode conter a si mesmo.',
            'components.*.product_id.exists' => 'Um kit não pode conter outro kit.',
            'components.*.quantity.min' => 'A quantidade deve ser um número inteiro maior ou igual a 1.',
            'components.*.quantity.integer' => 'A quantidade deve ser um número inteiro maior ou igual a 1.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'sku' => 'SKU',
            'name' => 'nome',
            'replacement_cost' => 'custo de reposição',
            'cost_effective_from' => 'vigente desde',
            'packaging_cost' => 'embalagem',
            'is_active' => 'ativo',
            'is_kit' => 'kit',
            'components' => 'componentes',
            'components.*.product_id' => 'produto',
            'components.*.quantity' => 'quantidade',
        ];
    }

    /**
     * Validate and persist the product (create or update), recording the cost history.
     */
    public function save(): Product
    {
        $this->sku = trim($this->sku);
        $this->name = trim($this->name);
        $this->replacement_cost = $this->normalizeNumber($this->replacement_cost);
        $this->packaging_cost = $this->normalizeNumber($this->packaging_cost);

        if (! $this->is_kit) {
            $this->components = [];
        }

        $this->validate();

        $product = DB::transaction(function (): Product {
            $product = $this->product ?? new Product;
            $isNew = ! $product->exists;

            $product->fill([
                'sku' => $this->sku,
                'name' => $this->name,
                'packaging_cost' => Decimal::money($this->packaging_cost),
                'is_kit' => $this->is_kit,
                'is_active' => $this->is_active,
            ])->save();

            $product->components()->sync(array_map(
                fn (int $quantity): array => ['quantity' => $quantity],
                $this->componentQuantities(),
            ));

            if ($this->is_kit) {
                return $product;
            }

            if ($isNew || Decimal::compare($product->replacement_cost, $this->replacement_cost) !== 0) {
                app(ProductCostUpdater::class)->update(
                    $product,
                    $this->replacement_cost,
                    CarbonImmutable::parse($this->cost_effective_from),
                );
            }

            return $product;
        });

        $this->setProduct($product->refresh());

        return $product;
    }

    /**
     * Accept Brazilian input ("1.234,56") as well as plain decimals ("1234.56").
     */
    private function normalizeNumber(string $value): string
    {
        $value = str_replace(' ', '', trim($value));

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return $value;
    }
}
