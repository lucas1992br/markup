<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Profitability\WeightedAverages;

test('uses weighted averages instead of the simple average of percentages', function () {
    $items = [
        ['contribution_margin' => '10.00', 'quantity' => 1, 'gross_amount' => '100.00'],
        ['contribution_margin' => '90.00', 'quantity' => 9, 'gross_amount' => '300.00'],
    ];
    $averages = app(WeightedAverages::class);

    expect($averages->marginPerUnit($items))->toBe('10.00')
        ->and($averages->marginRate($items))->toBe('0.2500')
        ->and($averages->marginRate($items))->not->toBe('0.1750');
});

test('empty lists return null', function () {
    $averages = app(WeightedAverages::class);

    expect($averages->marginPerUnit([]))->toBeNull()
        ->and($averages->marginRate([]))->toBeNull()
        ->and($averages->marginPerUnitFromTotals('10.00', 0))->toBeNull()
        ->and($averages->marginRateFromTotals('10.00', '0.00'))->toBeNull();
});

test('gross of orders without revenue counts as zero in the margin rate', function () {
    $items = [
        ['contribution_margin' => '30.00', 'quantity' => 1, 'gross_amount' => '100.00', 'generates_revenue' => true],
        ['contribution_margin' => '-15.00', 'quantity' => 1, 'gross_amount' => '100.00', 'generates_revenue' => false],
    ];

    expect(app(WeightedAverages::class)->marginRate($items))->toBe('0.1500')
        ->and(app(WeightedAverages::class)->marginPerUnit($items))->toBe('7.50');
});

test('reads order items and their order status, ignoring items without margin', function () {
    $paid = Order::factory()->create();
    $canceled = Order::factory()->canceled()->create();
    $items = collect([
        OrderItem::factory()->for($paid)->create(['quantity' => 2, 'unit_price' => '50.00', 'gross_amount' => '100.00', 'contribution_margin' => '40.00']),
        OrderItem::factory()->for($canceled)->create(['quantity' => 1, 'unit_price' => '80.00', 'gross_amount' => '80.00', 'contribution_margin' => '-10.00']),
        OrderItem::factory()->for($paid)->unlinked()->create(['quantity' => 5, 'unit_price' => '20.00', 'gross_amount' => '100.00']),
    ])->each->load('order.orderStatus');

    $averages = app(WeightedAverages::class);

    expect($averages->marginPerUnit($items))->toBe('10.00')
        ->and($averages->marginRate($items))->toBe('0.3000');
});
