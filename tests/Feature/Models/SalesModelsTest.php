<?php

use App\Models\Import;
use App\Models\ImportError;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\Listing;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\ReconciliationStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

function salesImport(string $statusSlug = ImportStatus::PENDING): Import
{
    return Import::create([
        'user_id' => User::factory()->create()->id,
        'marketplace_account_id' => MarketplaceAccount::create([
            'marketplace_id' => Marketplace::fromSlug(Marketplace::SHOPEE)->id,
            'store_name' => 'Loja '.Str::random(6),
        ])->id,
        'import_type_id' => ImportType::fromSlug(ImportType::ORDERS)->id,
        'import_status_id' => ImportStatus::fromSlug($statusSlug)->id,
        'file_path' => 'imports/pedidos.xlsx',
        'original_filename' => 'pedidos.xlsx',
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function salesOrder(Import $import, array $attributes = []): Order
{
    return Order::create([
        'marketplace_account_id' => $import->marketplace_account_id,
        'order_code' => 'PED-'.Str::random(8),
        'sold_at' => '2026-11-10',
        'order_status_id' => OrderStatus::fromSlug(OrderStatus::PAID)->id,
        'gross_amount' => '100.00',
        'expected_net_amount' => '80.00',
        'import_id' => $import->id,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function salesItem(Order $order, array $attributes = []): OrderItem
{
    return OrderItem::create([
        'order_id' => $order->id,
        'external_listing_code' => 'LST-'.Str::random(6),
        'quantity' => 1,
        'unit_price' => '100.00',
        'gross_amount' => '100.00',
        'net_amount' => '80.00',
        ...$attributes,
    ]);
}

test('unlinked returns only items without a product and linked the others', function () {
    $order = salesOrder(salesImport());
    $product = Product::create(['sku' => 'CAN-01', 'name' => 'Caneca']);
    $linked = salesItem($order, ['product_id' => $product->id]);
    $unlinked = salesItem($order);

    expect(OrderItem::unlinked()->pluck('id')->all())->toBe([$unlinked->id])
        ->and(OrderItem::linked()->pluck('id')->all())->toBe([$linked->id]);
});

test('generatingRevenue excludes canceled and returned orders', function () {
    $import = salesImport();
    $revenueOrders = collect([OrderStatus::PAID, OrderStatus::SHIPPED, OrderStatus::DELIVERED])
        ->map(fn (string $slug): Order => salesOrder($import, ['order_status_id' => OrderStatus::fromSlug($slug)->id]));
    salesOrder($import, ['order_status_id' => OrderStatus::fromSlug(OrderStatus::CANCELED)->id]);
    salesOrder($import, ['order_status_id' => OrderStatus::fromSlug(OrderStatus::RETURNED)->id]);

    expect(Order::generatingRevenue()->orderBy('id')->pluck('id')->all())->toBe($revenueOrders->pluck('id')->all());
});

test('soldBetween includes both boundary dates', function () {
    $import = salesImport();
    salesOrder($import, ['sold_at' => '2026-10-31']);
    $first = salesOrder($import, ['sold_at' => '2026-11-01']);
    $last = salesOrder($import, ['sold_at' => '2026-11-30']);
    salesOrder($import, ['sold_at' => '2026-12-01']);

    expect(Order::soldBetween(Carbon::parse('2026-11-01'), '2026-11-30')->orderBy('id')->pluck('id')->all())
        ->toBe([$first->id, $last->id]);
});

test('import, order and item relations load', function () {
    $import = salesImport();
    $order = salesOrder($import, ['reconciliation_status_id' => ReconciliationStatus::fromSlug(ReconciliationStatus::RECONCILED)->id]);
    $product = Product::create(['sku' => 'CAN-02', 'name' => 'Caneca']);
    $listing = Listing::create(['product_id' => $product->id, 'marketplace_account_id' => $import->marketplace_account_id, 'listing_code' => 'SHP-1']);
    $item = salesItem($order, ['product_id' => $product->id, 'listing_id' => $listing->id]);
    $error = ImportError::create(['import_id' => $import->id, 'row_number' => 7, 'message' => 'SKU ausente', 'row_data' => ['pedido' => 'X1']]);

    expect($import->orders->pluck('id')->all())->toBe([$order->id])
        ->and($import->errors->pluck('id')->all())->toBe([$error->id])
        ->and($import->user->imports->pluck('id')->all())->toBe([$import->id])
        ->and($import->marketplaceAccount->imports->pluck('id')->all())->toBe([$import->id])
        ->and($import->marketplaceAccount->orders->pluck('id')->all())->toBe([$order->id])
        ->and($import->importType->imports->pluck('id')->all())->toBe([$import->id])
        ->and($import->importStatus->imports->pluck('id')->all())->toBe([$import->id])
        ->and($order->items->pluck('id')->all())->toBe([$item->id])
        ->and($order->import->is($import))->toBeTrue()
        ->and($order->orderStatus->orders->pluck('id')->all())->toBe([$order->id])
        ->and($order->reconciliationStatus->orders->pluck('id')->all())->toBe([$order->id])
        ->and($item->order->is($order))->toBeTrue()
        ->and($item->product->is($product))->toBeTrue()
        ->and($item->listing->is($listing))->toBeTrue()
        ->and($product->orderItems->pluck('id')->all())->toBe([$item->id])
        ->and($listing->orderItems->pluck('id')->all())->toBe([$item->id])
        ->and($error->import->is($import))->toBeTrue()
        ->and($error->fresh()->row_data)->toBe(['pedido' => 'X1']);
});

test('reconciliation status is optional and sales amounts are cast', function () {
    $order = salesOrder(salesImport(), ['gross_amount' => '100.5'])->fresh();

    expect($order->reconciliationStatus)->toBeNull()
        ->and($order->gross_amount)->toBe('100.50')
        ->and($order->fees)->toBe('0.00')
        ->and($order->sold_at->toDateString())->toBe('2026-11-10');
});

test('markAs moves the import through its statuses and isFinal follows the status', function () {
    $this->freezeSecond();
    $import = salesImport();

    expect($import->isFinal())->toBeFalse();

    $import->markAs(ImportStatus::PROCESSING);

    expect($import->fresh()->importStatus->slug)->toBe(ImportStatus::PROCESSING)
        ->and($import->isFinal())->toBeFalse()
        ->and($import->started_at?->equalTo(now()))->toBeTrue()
        ->and($import->finished_at)->toBeNull();

    $import->markAs(ImportStatus::COMPLETED_WITH_ERRORS);

    expect($import->fresh()->importStatus->slug)->toBe(ImportStatus::COMPLETED_WITH_ERRORS)
        ->and($import->isFinal())->toBeTrue()
        ->and($import->finished_at?->equalTo(now()))->toBeTrue();
});
