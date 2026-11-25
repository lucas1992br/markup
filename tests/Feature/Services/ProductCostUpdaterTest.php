<?php

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Costs\ProductCostUpdater;
use Carbon\CarbonImmutable;

test('a new cost creates history and updates the replacement cost', function () {
    $product = Product::factory()->create(['replacement_cost' => '10.00']);
    ProductCost::factory()->for($product)->create(['cost' => '10.00', 'effective_from' => '2026-01-01']);

    app(ProductCostUpdater::class)->update($product, '12.5', CarbonImmutable::parse('2026-06-01'));

    expect($product->refresh()->replacement_cost)->toBe('12.50')
        ->and($product->costs()->orderBy('effective_from')->pluck('cost')->all())->toBe(['10.00', '12.50']);
});

test('a retroactive cost does not change the replacement cost', function () {
    $product = Product::factory()->create(['replacement_cost' => '12.00']);
    ProductCost::factory()->for($product)->create(['cost' => '12.00', 'effective_from' => '2026-06-01']);

    app(ProductCostUpdater::class)->update($product, '9.00', CarbonImmutable::parse('2026-01-01'));

    expect($product->refresh()->replacement_cost)->toBe('12.00')
        ->and($product->costs()->count())->toBe(2)
        ->and($product->costs()->whereDate('effective_from', '2026-01-01')->value('cost'))->toBe('9.00');
});

test('the same effective date updates the existing row instead of duplicating it', function () {
    $product = Product::factory()->create(['replacement_cost' => '10.00']);
    ProductCost::factory()->for($product)->create(['cost' => '10.00', 'effective_from' => '2026-06-01']);

    app(ProductCostUpdater::class)->update($product, '11.00', CarbonImmutable::parse('2026-06-01 15:00:00'));

    expect($product->costs()->sole()->cost)->toBe('11.00')
        ->and($product->refresh()->replacement_cost)->toBe('11.00');
});

test('existing order item cost snapshots stay unchanged', function () {
    $product = Product::factory()->create(['replacement_cost' => '10.00']);
    $item = OrderItem::factory()->for($product)->create(['unit_cost' => '10.00', 'packaging_cost' => '1.00']);

    app(ProductCostUpdater::class)->update($product, '15.00', CarbonImmutable::parse('2026-06-01'));

    expect($item->refresh()->unit_cost)->toBe('10.00')
        ->and($item->packaging_cost)->toBe('1.00')
        ->and($product->refresh()->replacement_cost)->toBe('15.00');
});
