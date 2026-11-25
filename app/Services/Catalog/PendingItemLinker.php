<?php

namespace App\Services\Catalog;

use App\Models\Listing;
use App\Models\OrderItem;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Profitability\OrderItemCostingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Retroactively links the pending order items of a listing (US-4.1, US-2.4): every unlinked item
 * sold by the listing account with the same `external_listing_code` and `external_variation`
 * receives the listing product, and its cost snapshot (cost in force on each `sold_at`) and
 * contribution margin are computed by {@see OrderItemCostingService}.
 *
 * Runs in one transaction and is idempotent: items already linked are never touched again.
 */
class PendingItemLinker
{
    public function __construct(private readonly OrderItemCostingService $costing) {}

    /**
     * Link the pending items matching the listing, returning how many were linked.
     *
     * @throws KitWithoutComponentsException when the listing product is a kit without components.
     */
    public function linkListing(Listing $listing): int
    {
        return DB::transaction(function () use ($listing): int {
            $linked = 0;

            OrderItem::query()
                ->unlinked()
                ->where('external_listing_code', $listing->listing_code)
                ->where('external_variation', $listing->variation ?? '')
                ->whereHas('order', fn (Builder $order) => $order->where('marketplace_account_id', $listing->marketplace_account_id))
                ->with('order.orderStatus')
                ->lockForUpdate()
                ->chunkById(500, function (Collection $items) use ($listing, &$linked): void {
                    foreach ($items as $item) {
                        $item->fill([
                            'product_id' => $listing->product_id,
                            'listing_id' => $listing->id,
                            'unit_cost' => null,
                            'packaging_cost' => null,
                        ]);

                        $this->costing->apply($item);
                        $linked++;
                    }
                });

            return $linked;
        });
    }
}
