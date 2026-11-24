<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string $replacement_cost
 * @property string $packaging_cost
 * @property bool $is_kit
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ProductComponent|null $pivot
 * @property-read Collection<int, ProductCost> $costs
 * @property-read Collection<int, Listing> $listings
 * @property-read Collection<int, OrderItem> $orderItems
 * @property-read Collection<int, Product> $components
 * @property-read Collection<int, Product> $kits
 */
#[Fillable(['sku', 'name', 'replacement_cost', 'packaging_cost', 'is_kit', 'is_active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use AuditsChanges, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'replacement_cost' => '0.00',
        'packaging_cost' => '0.00',
        'is_kit' => false,
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'replacement_cost' => 'decimal:2',
            'packaging_cost' => 'decimal:2',
            'is_kit' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Restrict the query to products available for new listings and sales.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Get the cost history of the product.
     *
     * @return HasMany<ProductCost, $this>
     */
    public function costs(): HasMany
    {
        return $this->hasMany(ProductCost::class);
    }

    /**
     * Get the marketplace listings linked to the product.
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Get the sold order items linked to the product.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the products that compose this kit, with the `quantity` of each on the pivot.
     *
     * @return BelongsToMany<Product, $this, ProductComponent, 'pivot'>
     */
    public function components(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_components', 'kit_product_id', 'component_product_id')
            ->using(ProductComponent::class)
            ->withPivot(['id', 'quantity'])
            ->withTimestamps();
    }

    /**
     * Get the kits this product is a component of, with the `quantity` used on the pivot.
     *
     * @return BelongsToMany<Product, $this, ProductComponent, 'pivot'>
     */
    public function kits(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_components', 'component_product_id', 'kit_product_id')
            ->using(ProductComponent::class)
            ->withPivot(['id', 'quantity'])
            ->withTimestamps();
    }
}
