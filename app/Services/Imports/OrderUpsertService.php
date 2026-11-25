<?php

namespace App\Services\Imports;

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ImportedOrderItem;
use App\Models\Import;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Profitability\OrderAllocator;
use App\Services\Profitability\OrderItemCostingService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes one imported order (US-3.2, US-3.3), idempotently: the order is matched by
 * `(marketplace_account_id, order_code)` and updated in place, its items are recreated, linked to
 * the internal product through the account listing (`listing_code` + `variation`), allocated by
 * {@see OrderAllocator} and costed by {@see OrderItemCostingService}. Everything happens in one
 * transaction per order, so a failure never leaves a half-written order.
 */
class OrderUpsertService
{
    public function __construct(
        private readonly OrderAllocator $allocator,
        private readonly OrderItemCostingService $costing,
    ) {}

    /**
     * Create or update the order of the account, recording the import that wrote it last.
     *
     * @throws KitWithoutComponentsException when an item is linked to a kit without components.
     */
    public function upsert(MarketplaceAccount $account, ImportedOrder $importedOrder, Import $import): Order
    {
        return DB::transaction(function () use ($account, $importedOrder, $import): Order {
            $status = OrderStatus::fromSlug($importedOrder->statusSlug);

            $order = Order::query()
                ->where('marketplace_account_id', $account->id)
                ->where('order_code', $importedOrder->orderCode)
                ->lockForUpdate()
                ->first() ?? new Order([
                    'marketplace_account_id' => $account->id,
                    'order_code' => $importedOrder->orderCode,
                ]);

            $order->fill([
                'sold_at' => $importedOrder->soldAt->toDateString(),
                'order_status_id' => $status->id,
                'gross_amount' => $importedOrder->grossAmount,
                'fees' => $importedOrder->fees,
                'seller_shipping' => $importedOrder->sellerShipping,
                'other_discounts' => $importedOrder->otherDiscounts,
                'expected_net_amount' => $importedOrder->expectedNetAmount,
                'return_cost' => $importedOrder->returnCost,
                'expected_payout_date' => $importedOrder->expectedPayoutDate?->toDateString(),
                'import_id' => $import->id,
            ]);

            if ($importedOrder->receivedNetAmount !== null) {
                $order->received_net_amount = $importedOrder->receivedNetAmount;
            }

            if ($importedOrder->payoutDate !== null) {
                $order->payout_date = $importedOrder->payoutDate;
            }

            $order->save();
            $order->setRelation('orderStatus', $status);
            $order->items()->delete();

            $items = $this->buildItems($account, $importedOrder);

            $this->allocator->allocate($order, $items);

            foreach ($items as $item) {
                $item->order()->associate($order);
                $this->costing->apply($item);
            }

            return $order->setRelation('items', new Collection($items));
        });
    }

    /**
     * Build the (unsaved) order items, linking each one to the product of the matching listing.
     *
     * @return list<OrderItem>
     */
    private function buildItems(MarketplaceAccount $account, ImportedOrder $importedOrder): array
    {
        $listings = Listing::query()
            ->where('marketplace_account_id', $account->id)
            ->whereIn('listing_code', array_unique(array_map(
                fn (ImportedOrderItem $item): string => $item->listingCode,
                $importedOrder->items,
            )))
            ->get()
            ->keyBy(fn (Listing $listing): string => $this->listingKey($listing->listing_code, $listing->variation));

        return array_map(function (ImportedOrderItem $importedItem) use ($listings): OrderItem {
            /** @var Listing|null $listing */
            $listing = $listings->get($this->listingKey($importedItem->listingCode, $importedItem->variation));

            return new OrderItem([
                'product_id' => $listing?->product_id,
                'listing_id' => $listing?->id,
                'external_listing_code' => $importedItem->listingCode,
                'external_sku' => $importedItem->sku,
                'external_variation' => $importedItem->variation,
                'quantity' => $importedItem->quantity,
                'unit_price' => $importedItem->unitPrice,
                'gross_amount' => $importedItem->grossAmount,
            ]);
        }, $importedOrder->items);
    }

    /**
     * Key identifying a listing of the account by code and variation.
     */
    private function listingKey(string $listingCode, string $variation): string
    {
        return $listingCode."\u{0}".$variation;
    }
}
