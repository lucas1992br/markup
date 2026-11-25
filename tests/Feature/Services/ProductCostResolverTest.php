<?php

use App\Models\Product;
use App\Models\ProductCost;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Costs\ProductCostResolver;
use Carbon\CarbonImmutable;

/**
 * Simple product with a cost history of 10,00 from 01/01 and 12,00 from 01/06.
 */
function productWithHistory(string $replacementCost = '12.00'): Product
{
    $product = Product::factory()->create(['replacement_cost' => $replacementCost]);

    ProductCost::factory()->for($product)->create(['cost' => '10.00', 'effective_from' => '2026-01-01']);
    ProductCost::factory()->for($product)->create(['cost' => '12.00', 'effective_from' => '2026-06-01']);

    return $product;
}

test('simple product uses the cost in force on the sale date', function () {
    $product = productWithHistory();
    $resolver = app(ProductCostResolver::class);

    expect($resolver->costAt($product, CarbonImmutable::parse('2026-03-15')))->toBe('10.00')
        ->and($resolver->costAt($product, CarbonImmutable::parse('2026-06-10')))->toBe('12.00')
        ->and($resolver->costAt($product, CarbonImmutable::parse('2026-06-01 08:00:00')))->toBe('12.00');
});

test('falls back to the replacement cost when there is no earlier history', function () {
    $product = productWithHistory(replacementCost: '12.00');

    expect(app(ProductCostResolver::class)->costAt($product, CarbonImmutable::parse('2025-12-31')))->toBe('12.00');

    $withoutHistory = Product::factory()->create(['replacement_cost' => '7.35']);

    expect(app(ProductCostResolver::class)->costAt($withoutHistory, CarbonImmutable::parse('2026-03-15')))->toBe('7.35');
});

test('kit cost is the weighted sum of its components', function () {
    $componentA = Product::factory()->create(['replacement_cost' => '10.00']);
    $componentB = Product::factory()->create(['replacement_cost' => '5.00']);
    $kit = Product::factory()->create(['is_kit' => true, 'replacement_cost' => '0.00']);
    $kit->components()->attach([$componentA->id => ['quantity' => 2], $componentB->id => ['quantity' => 1]]);

    $resolver = app(ProductCostResolver::class);

    expect($resolver->costAt($kit, CarbonImmutable::parse('2026-03-15')))->toBe('25.00')
        ->and($resolver->currentCost($kit->load('components')))->toBe('25.00');
});

test('kit uses the cost of its components on the sale date', function () {
    $componentA = productWithHistory();
    $componentB = Product::factory()->create(['replacement_cost' => '5.00']);
    ProductCost::factory()->for($componentB)->create(['cost' => '5.00', 'effective_from' => '2026-01-01']);
    $kit = Product::factory()->create(['is_kit' => true]);
    $kit->components()->attach([$componentA->id => ['quantity' => 2], $componentB->id => ['quantity' => 1]]);

    $resolver = app(ProductCostResolver::class);

    expect($resolver->costAt($kit, CarbonImmutable::parse('2026-03-15')))->toBe('25.00')
        ->and($resolver->costAt($kit, CarbonImmutable::parse('2026-06-10')))->toBe('29.00');
});

test('packaging cost is the current one of the product, the kit own for kits', function () {
    $component = Product::factory()->create(['packaging_cost' => '3.00']);
    $kit = Product::factory()->create(['is_kit' => true, 'packaging_cost' => '1.50']);
    $kit->components()->attach($component->id, ['quantity' => 2]);

    $resolver = app(ProductCostResolver::class);

    expect($resolver->packagingCost($component))->toBe('3.00')
        ->and($resolver->packagingCost($kit))->toBe('1.50');
});

test('kit without components throws a domain exception', function () {
    $kit = Product::factory()->create(['is_kit' => true]);

    app(ProductCostResolver::class)->costAt($kit, CarbonImmutable::parse('2026-03-15'));
})->throws(KitWithoutComponentsException::class);
