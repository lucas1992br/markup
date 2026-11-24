<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\ProductCostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property string $cost
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Product $product
 */
#[Fillable(['product_id', 'cost', 'effective_from'])]
class ProductCost extends Model
{
    /** @use HasFactory<ProductCostFactory> */
    use AuditsChanges, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    /**
     * Get the product this cost applies to.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
