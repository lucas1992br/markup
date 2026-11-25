<?php

namespace App\Services\Catalog;

use App\Models\Listing;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pending (unlinked) order items grouped by store account + listing code + platform SKU +
 * variation (US-4.1), and the linking of a whole group to an internal product.
 *
 * Each group row exposes `marketplace_account_id`, `external_listing_code`, `external_sku`,
 * `external_variation`, `items_count`, `gross_total` and `first_sold_at`.
 */
class UnlinkedSkuGroups
{
    public function __construct(private readonly PendingItemLinker $linker) {}

    /**
     * Grouped query of the pending items, without ordering.
     *
     * @return Builder<OrderItem>
     */
    public function query(): Builder
    {
        return OrderItem::query()
            ->unlinked()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->groupBy('orders.marketplace_account_id', 'order_items.external_listing_code', 'order_items.external_sku', 'order_items.external_variation')
            ->select([
                'orders.marketplace_account_id',
                'order_items.external_listing_code',
                'order_items.external_sku',
                'order_items.external_variation',
            ])
            ->selectRaw('count(*) as items_count')
            ->selectRaw('sum(order_items.gross_amount) as gross_total')
            ->selectRaw('min(orders.sold_at) as first_sold_at');
    }

    /**
     * Number of pending groups (badge of the "SKUs não vinculados" menu item).
     */
    public function count(): int
    {
        return DB::query()->fromSub($this->query()->toBase(), 'pending_groups')->count();
    }

    /**
     * Pending items of one group.
     *
     * @return Builder<OrderItem>
     */
    public function itemsOf(int $accountId, string $listingCode, ?string $sku, string $variation): Builder
    {
        return OrderItem::query()
            ->unlinked()
            ->where('external_listing_code', $listingCode)
            ->where('external_variation', $variation)
            ->when(
                $sku === null,
                fn (Builder $query) => $query->whereNull('external_sku'),
                fn (Builder $query) => $query->where('external_sku', $sku),
            )
            ->whereHas('order', fn (Builder $order) => $order->where('marketplace_account_id', $accountId));
    }

    /**
     * Link the pending items of the account listing code + variation to the product, creating the
     * listing (whose observer links the items) or, when it already exists, linking the items to
     * it. Returns how many items were linked. Runs in one transaction.
     */
    public function link(int $productId, int $accountId, string $listingCode, ?string $sku, string $variation): int
    {
        return DB::transaction(function () use ($productId, $accountId, $listingCode, $sku, $variation): int {
            $listing = Listing::query()
                ->where('marketplace_account_id', $accountId)
                ->where('listing_code', $listingCode)
                ->where('variation', $variation)
                ->first();

            if ($listing !== null) {
                return $this->linker->linkListing($listing);
            }

            $listing = Listing::query()->create([
                'product_id' => $productId,
                'marketplace_account_id' => $accountId,
                'listing_code' => $listingCode,
                'marketplace_sku' => $sku,
                'variation' => $variation,
            ]);

            return $listing->orderItems()->count();
        });
    }
}
