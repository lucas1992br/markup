<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OrderFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

/**
 * @property int $id
 * @property int $marketplace_account_id
 * @property string $order_code
 * @property CarbonImmutable $sold_at
 * @property int $order_status_id
 * @property string $gross_amount
 * @property string $fees
 * @property string $seller_shipping
 * @property string $other_discounts
 * @property string $expected_net_amount
 * @property string $return_cost
 * @property string|null $received_net_amount
 * @property CarbonImmutable|null $expected_payout_date
 * @property CarbonImmutable|null $payout_date
 * @property int|null $reconciliation_status_id
 * @property int $import_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MarketplaceAccount $marketplaceAccount
 * @property-read OrderStatus $orderStatus
 * @property-read ReconciliationStatus|null $reconciliationStatus
 * @property-read Import $import
 * @property-read Collection<int, OrderItem> $items
 */
#[Fillable([
    'marketplace_account_id',
    'order_code',
    'sold_at',
    'order_status_id',
    'gross_amount',
    'fees',
    'seller_shipping',
    'other_discounts',
    'expected_net_amount',
    'return_cost',
    'received_net_amount',
    'expected_payout_date',
    'payout_date',
    'reconciliation_status_id',
    'import_id',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'fees' => '0.00',
        'seller_shipping' => '0.00',
        'other_discounts' => '0.00',
        'return_cost' => '0.00',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sold_at' => 'date',
            'gross_amount' => 'decimal:2',
            'fees' => 'decimal:2',
            'seller_shipping' => 'decimal:2',
            'other_discounts' => 'decimal:2',
            'expected_net_amount' => 'decimal:2',
            'return_cost' => 'decimal:2',
            'received_net_amount' => 'decimal:2',
            'expected_payout_date' => 'date',
            'payout_date' => 'date',
        ];
    }

    /**
     * Restrict the query to orders sold between the given dates (both inclusive).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function soldBetween(Builder $query, DateTimeInterface|string $from, DateTimeInterface|string $to): void
    {
        $query->whereBetween('sold_at', [
            Date::parse($from)->toDateString(),
            Date::parse($to)->toDateString(),
        ]);
    }

    /**
     * Restrict the query to orders whose status counts as revenue (excludes canceled and returned).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function generatingRevenue(Builder $query): void
    {
        $query->whereHas('orderStatus', fn (Builder $status) => $status->where('generates_revenue', true));
    }

    /**
     * Get the store account that sold the order.
     *
     * @return BelongsTo<MarketplaceAccount, $this>
     */
    public function marketplaceAccount(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAccount::class);
    }

    /**
     * Get the marketplace status of the order.
     *
     * @return BelongsTo<OrderStatus, $this>
     */
    public function orderStatus(): BelongsTo
    {
        return $this->belongsTo(OrderStatus::class);
    }

    /**
     * Get the payout reconciliation status, when already reconciled.
     *
     * @return BelongsTo<ReconciliationStatus, $this>
     */
    public function reconciliationStatus(): BelongsTo
    {
        return $this->belongsTo(ReconciliationStatus::class);
    }

    /**
     * Get the import that last wrote the order.
     *
     * @return BelongsTo<Import, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /**
     * Get the items sold in the order.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
