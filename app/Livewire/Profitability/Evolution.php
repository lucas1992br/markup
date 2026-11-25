<?php

namespace App\Livewire\Profitability;

use App\Models\Product;
use App\Services\Profitability\MarginEvolution;
use App\Services\Profitability\MarginEvolutionResult;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Margin evolution (`profitability.evolution`, permission `view-analytics`, US-5.6): SKU selector
 * and a line chart of the monthly weighted MC % of the last 12 months — one series per marketplace
 * plus the consolidated one — with the target margin of each competence as a reference line.
 * Months without sales are gaps (`null`), never zero.
 *
 * Every value comes from {@see MarginEvolution}.
 *
 * @property-read MarginEvolutionResult|null $evolution
 * @property-read array{labels: list<string>, series: list<array{name: string, data: list<float|null>, curve?: string}>} $chart
 */
#[Title('Evolução de margem')]
class Evolution extends Component
{
    /** Number of months shown. */
    public const int MONTHS = 12;

    /** Selected product (id); null shows the empty state. */
    #[Url]
    public ?int $product = null;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('view-analytics');

        $this->normalizeProduct();
    }

    /**
     * Drop a selection that does not match a product.
     */
    public function updatedProduct(): void
    {
        $this->normalizeProduct();
    }

    /**
     * Products offered by the selector ("SKU — Nome").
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
     * Selected product, if any.
     */
    #[Computed]
    public function selectedProduct(): ?Product
    {
        return $this->product === null ? null : Product::query()->find($this->product);
    }

    /**
     * Monthly MC % of the selected product.
     */
    #[Computed]
    public function evolution(): ?MarginEvolutionResult
    {
        $product = $this->selectedProduct;

        return $product === null ? null : app(MarginEvolution::class)->forProduct($product, self::MONTHS);
    }

    /**
     * Chart data in percentage points: one series per marketplace, the consolidated one and the
     * target margin (when any competence has it). `null` values are gaps.
     *
     * @return array{labels: list<string>, series: list<array{name: string, data: list<float|null>, curve?: string}>}
     */
    #[Computed]
    public function chart(): array
    {
        $evolution = $this->evolution;

        if ($evolution === null) {
            return ['labels' => [], 'series' => []];
        }

        $series = [];

        foreach ($evolution->byMarketplace as $marketplaceName => $rates) {
            $series[] = ['name' => $marketplaceName, 'data' => $this->toPoints($rates)];
        }

        $series[] = ['name' => 'Consolidado', 'data' => $this->toPoints($evolution->consolidated)];

        if (array_filter($evolution->targetMargins, fn (?string $rate): bool => $rate !== null) !== []) {
            $series[] = ['name' => 'Margem desejada', 'data' => $this->toPoints($evolution->targetMargins), 'curve' => 'step'];
        }

        return [
            'labels' => array_map(fn (CarbonImmutable $month): string => Format::competence($month), $evolution->months),
            'series' => $series,
        ];
    }

    public function render(): View
    {
        return view('livewire.profitability.evolution');
    }

    /**
     * Fractions to percentage points, keeping gaps.
     *
     * @param  list<string|null>  $rates
     * @return list<float|null>
     */
    private function toPoints(array $rates): array
    {
        return array_map(fn (?string $rate): ?float => $rate === null ? null : round((float) $rate * 100, 2), $rates);
    }

    /**
     * Keep the selection only when it matches an existing product.
     */
    private function normalizeProduct(): void
    {
        if ($this->product !== null && ! Product::query()->whereKey($this->product)->exists()) {
            $this->product = null;
        }
    }
}
