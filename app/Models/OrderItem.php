<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property int|null $listing_id
 * @property string $external_listing_code
 * @property string|null $external_sku
 * @property string $external_variation
 * @property int $quantity
 * @property string $unit_price
 * @property string $gross_amount
 * @property string $allocated_fees
 * @property string $allocated_shipping
 * @property string $allocated_discounts
 * @property string $net_amount
 * @property string $allocated_return_cost
 * @property string|null $unit_cost
 * @property string|null $packaging_cost
 * @property string|null $tax_amount
 * @property string|null $contribution_margin
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read Product|null $product
 * @property-read Listing|null $listing
 */
#[Fillable([
    'order_id',
    'product_id',
    'listing_id',
    'external_listing_code',
    'external_sku',
    'external_variation',
    'quantity',
    'unit_price',
    'gross_amount',
    'allocated_fees',
    'allocated_shipping',
    'allocated_discounts',
    'net_amount',
    'allocated_return_cost',
    'unit_cost',
    'packaging_cost',
    'tax_amount',
    'contribution_margin',
])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'external_variation' => '',
        'allocated_fees' => '0.00',
        'allocated_shipping' => '0.00',
        'allocated_discounts' => '0.00',
        'allocated_return_cost' => '0.00',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'allocated_fees' => 'decimal:2',
            'allocated_shipping' => 'decimal:2',
            'allocated_discounts' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'allocated_return_cost' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'packaging_cost' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'contribution_margin' => 'decimal:2',
        ];
    }

    /**
     * Restrict the query to items not yet linked to a product (SKU não vinculado).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function unlinked(Builder $query): void
    {
        $query->whereNull('product_id');
    }

    /**
     * Restrict the query to items already linked to a product.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function linked(Builder $query): void
    {
        $query->whereNotNull('product_id');
    }

    /**
     * Get the order the item belongs to.
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the product the item was linked to, if any.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the listing the item was sold through, if known.
     *
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
