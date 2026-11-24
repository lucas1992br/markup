<?php

use App\Models\FixedExpense;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\ImportStatus;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\ProductCost;
use App\Models\User;
use App\Support\Decimal;
use Database\Seeders\RolePermissionSeeder;

test('each factory creates a valid persisted record', function (string $model) {
    $records = $model::factory()->count(3)->create();

    expect($records)->toHaveCount(3)
        ->and($model::query()->whereKey($records->modelKeys())->count())->toBe(3);
})->with([
    User::class,
    MarketplaceAccount::class,
    Product::class,
    ProductCost::class,
    ProductComponent::class,
    Listing::class,
    MarketplaceFee::class,
    Import::class,
    ImportError::class,
    Order::class,
    OrderItem::class,
    FixedExpense::class,
    PricingParameter::class,
]);

test('kit state creates a kit with two components and pivot quantities', function () {
    $kit = Product::factory()->kit()->create();

    expect($kit->is_kit)->toBeTrue()
        ->and($kit->components)->toHaveCount(2)
        ->and($kit->components->every(fn (Product $component): bool => ! $component->is_kit && $component->pivot->quantity >= 1))->toBeTrue();
});

test('product inactive state disables the product', function () {
    expect(Product::factory()->inactive()->create()->is_active)->toBeFalse()
        ->and(Product::factory()->create()->is_kit)->toBeFalse();
});

test('canceled and returned states set the order status', function () {
    $canceled = Order::factory()->canceled()->create();
    $returned = Order::factory()->returned()->create();

    expect($canceled->orderStatus->slug)->toBe(OrderStatus::CANCELED)
        ->and($returned->orderStatus->slug)->toBe(OrderStatus::RETURNED)
        ->and(Decimal::compare($returned->return_cost, '0'))->toBe(1)
        ->and(Order::factory()->create()->orderStatus->slug)->toBe(OrderStatus::PAID);
});

test('forAccount places the order and its import on the given account', function () {
    $account = MarketplaceAccount::factory()->create();

    $order = Order::factory()->forAccount($account)->create();

    expect($order->marketplace_account_id)->toBe($account->id)
        ->and($order->import->marketplace_account_id)->toBe($account->id);
});

test('order amounts are coherent', function () {
    foreach (Order::factory()->count(10)->create() as $order) {
        $deductions = Decimal::add($order->fees, $order->seller_shipping, $order->other_discounts);

        expect(Decimal::compare($order->expected_net_amount, $order->gross_amount))->toBeLessThanOrEqual(0)
            ->and(Decimal::compare($order->expected_net_amount, '0'))->toBeGreaterThanOrEqual(0)
            ->and(Decimal::money(Decimal::sub($order->gross_amount, $deductions)))->toBe($order->expected_net_amount);
    }
});

test('order item gross amount is quantity times unit price', function () {
    foreach (OrderItem::factory()->count(10)->create() as $item) {
        expect($item->gross_amount)->toBe(Decimal::money(Decimal::mul($item->quantity, $item->unit_price)))
            ->and($item->net_amount)->toBe($item->gross_amount);
    }

    $item = OrderItem::factory()->create(['quantity' => 3, 'unit_price' => '19.90']);

    expect($item->gross_amount)->toBe('59.70');
});

test('unlinked state leaves the item without product and forProduct links it', function () {
    $product = Product::factory()->create();

    $unlinked = OrderItem::factory()->unlinked()->create();
    $linked = OrderItem::factory()->forProduct($product)->create();

    expect($unlinked->product_id)->toBeNull()
        ->and($unlinked->listing_id)->toBeNull()
        ->and(OrderItem::unlinked()->pluck('id')->all())->toBe([$unlinked->id])
        ->and($linked->product->is($product))->toBeTrue();
});

test('import states set the expected status', function () {
    $processing = Import::factory()->processing()->create();
    $failed = Import::factory()->failed()->create();

    expect(Import::factory()->create()->importStatus->slug)->toBe(ImportStatus::PENDING)
        ->and($processing->importStatus->slug)->toBe(ImportStatus::PROCESSING)
        ->and($processing->started_at)->not->toBeNull()
        ->and($processing->isFinal())->toBeFalse()
        ->and($failed->importStatus->slug)->toBe(ImportStatus::FAILED)
        ->and($failed->failure_message)->not->toBeEmpty()
        ->and($failed->isFinal())->toBeTrue();
});

test('fixed expense recurring state and competence on the first day', function () {
    $expense = FixedExpense::factory()->recurring()->create();

    expect($expense->is_recurring)->toBeTrue()
        ->and($expense->fresh()->competence_month->day)->toBe(1)
        ->and(FixedExpense::factory()->create()->is_recurring)->toBeFalse();
});

test('role states grant the access matrix permissions', function (string $state, string $role) {
    $user = User::factory()->{$state}()->create();

    $expected = $role === 'admin' ? RolePermissionSeeder::PERMISSIONS : RolePermissionSeeder::ROLE_PERMISSIONS[$role];

    expect($user->hasRole($role))->toBeTrue()
        ->and($user->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe(collect($expected)->sort()->values()->all());
})->with([
    ['admin', 'admin'],
    ['financeiro', 'financeiro'],
    ['operacional', 'operacional'],
]);

test('user inactive state blocks the user', function () {
    expect(User::factory()->inactive()->create()->is_active)->toBeFalse();
});
