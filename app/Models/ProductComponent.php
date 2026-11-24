<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\ProductComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int $kit_product_id
 * @property int $component_product_id
 * @property int $quantity
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Product $kit
 * @property-read Product $component
 */
#[Fillable(['kit_product_id', 'component_product_id', 'quantity'])]
class ProductComponent extends Pivot
{
    /** @use HasFactory<ProductComponentFactory> */
    use AuditsChanges, HasFactory;

    /**
     * The pivot table has its own auto-incrementing `id`.
     *
     * @var bool
     */
    public $incrementing = true;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'product_components';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * Get the kit product.
     *
     * @return BelongsTo<Product, $this>
     */
    public function kit(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'kit_product_id');
    }

    /**
     * Get the component product.
     *
     * @return BelongsTo<Product, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
    }
}
