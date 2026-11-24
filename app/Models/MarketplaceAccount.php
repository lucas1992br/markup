<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\MarketplaceAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $marketplace_id
 * @property string $store_name
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Marketplace $marketplace
 * @property-read Collection<int, Listing> $listings
 * @property-read Collection<int, MarketplaceFee> $fees
 * @property-read Collection<int, Import> $imports
 * @property-read Collection<int, Order> $orders
 */
#[Fillable(['marketplace_id', 'store_name', 'is_active'])]
class MarketplaceAccount extends Model
{
    /** @use HasFactory<MarketplaceAccountFactory> */
    use AuditsChanges, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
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
            'is_active' => 'boolean',
        ];
    }

    /**
     * Restrict the query to accounts enabled for imports and listings.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Get the marketplace this store account belongs to.
     *
     * @return BelongsTo<Marketplace, $this>
     */
    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }

    /**
     * Get the listings published by this account.
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Get the fee configurations of this account over time.
     *
     * @return HasMany<MarketplaceFee, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(MarketplaceFee::class);
    }

    /**
     * Get the spreadsheet imports of this account.
     *
     * @return HasMany<Import, $this>
     */
    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    /**
     * Get the orders sold through this account.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
