<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Observers\ListingObserver;
use Carbon\CarbonImmutable;
use Database\Factories\ListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $product_id
 * @property int $marketplace_account_id
 * @property string $listing_code
 * @property string|null $marketplace_sku
 * @property string $variation
 * @property string|null $current_price
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Product $product
 * @property-read MarketplaceAccount $marketplaceAccount
 * @property-read Collection<int, OrderItem> $orderItems
 */
#[ObservedBy(ListingObserver::class)]
#[Fillable(['product_id', 'marketplace_account_id', 'listing_code', 'marketplace_sku', 'variation', 'current_price'])]
class Listing extends Model
{
    /** @use HasFactory<ListingFactory> */
    use AuditsChanges, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'variation' => '',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_price' => 'decimal:2',
        ];
    }

    /**
     * Get the product sold by this listing.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the store account that publishes this listing.
     *
     * @return BelongsTo<MarketplaceAccount, $this>
     */
    public function marketplaceAccount(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAccount::class);
    }

    /**
     * Get the order items sold through this listing.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
