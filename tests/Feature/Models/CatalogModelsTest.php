<?php

use App\Models\Listing;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\ProductCost;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * @param  array<string, mixed>  $attributes
 */
function catalogProduct(array $attributes = []): Product
{
    static $sequence = 0;
    $sequence++;

    return Product::create([
        'sku' => "SKU-{$sequence}",
        'name' => "Produto {$sequence}",
        'replacement_cost' => '10.00',
        ...$attributes,
    ]);
}

function catalogAccount(bool $isActive = true): MarketplaceAccount
{
    static $sequence = 0;
    $sequence++;

    return MarketplaceAccount::create([
        'marketplace_id' => Marketplace::fromSlug(Marketplace::MERCADO_LIVRE)->id,
        'store_name' => "Loja {$sequence}",
        'is_active' => $isActive,
    ]);
}

test('kit with two components returns components with pivot quantity', function () {
    $kit = catalogProduct(['is_kit' => true]);
    $mug = catalogProduct();
    $spoon = catalogProduct();

    $kit->components()->attach([$mug->id => ['quantity' => 2], $spoon->id => ['quantity' => 3]]);

    $components = $kit->fresh()->components->sortBy('id')->values();

    expect($components->pluck('id')->all())->toBe([$mug->id, $spoon->id])
        ->and($components->map(fn (Product $component): int => $component->pivot->quantity)->all())->toBe([2, 3])
        ->and($components->first()->pivot)->toBeInstanceOf(ProductComponent::class)
        ->and($mug->kits->pluck('id')->all())->toBe([$kit->id]);
});

test('catalog relations load', function () {
    $account = catalogAccount();
    $product = catalogProduct();
    $listing = Listing::create([
        'product_id' => $product->id,
        'marketplace_account_id' => $account->id,
        'listing_code' => 'MLB123',
        'current_price' => '99.90',
    ]);
    $fee = MarketplaceFee::create([
        'marketplace_account_id' => $account->id,
        'commission_rate' => '0.1450',
        'fixed_fee' => '6.75',
        'effective_from' => '2026-11-01',
    ]);
    $cost = ProductCost::create(['product_id' => $product->id, 'cost' => '12.30', 'effective_from' => '2026-10-01']);

    expect($product->listings->pluck('id')->all())->toBe([$listing->id])
        ->and($product->costs->pluck('id')->all())->toBe([$cost->id])
        ->and($account->marketplace->slug)->toBe(Marketplace::MERCADO_LIVRE)
        ->and($account->listings->pluck('id')->all())->toBe([$listing->id])
        ->and($account->fees->pluck('id')->all())->toBe([$fee->id])
        ->and($listing->product->is($product))->toBeTrue()
        ->and($listing->marketplaceAccount->is($account))->toBeTrue()
        ->and($fee->marketplaceAccount->is($account))->toBeTrue()
        ->and($cost->product->is($product))->toBeTrue();
});

test('catalog attributes are cast', function () {
    $fee = MarketplaceFee::create([
        'marketplace_account_id' => catalogAccount()->id,
        'commission_rate' => '0.145',
        'effective_from' => '2026-11-01',
    ])->fresh();
    $product = catalogProduct(['replacement_cost' => '10.5'])->fresh();

    expect($fee->commission_rate)->toBe('0.1450')
        ->and($fee->fixed_fee)->toBe('0.00')
        ->and($fee->effective_from->toDateString())->toBe('2026-11-01')
        ->and($product->replacement_cost)->toBe('10.50')
        ->and($product->is_kit)->toBeFalse();
});

test('active scopes exclude inactive accounts and products', function () {
    $activeAccount = catalogAccount();
    catalogAccount(isActive: false);
    $activeProduct = catalogProduct();
    catalogProduct(['is_active' => false]);

    expect(MarketplaceAccount::active()->pluck('id')->all())->toBe([$activeAccount->id])
        ->and(Product::active()->pluck('id')->all())->toBe([$activeProduct->id]);
});

test('updating a product logs only the changed fields', function () {
    $product = catalogProduct(['name' => 'Caneca']);

    $product->update(['name' => 'Caneca térmica', 'packaging_cost' => '0.00']);

    $activity = Activity::query()->forSubject($product)->forEvent('updated')->sole();

    expect($activity->attribute_changes->toArray())->toBe([
        'attributes' => ['name' => 'Caneca térmica'],
        'old' => ['name' => 'Caneca'],
    ]);
});

test('catalog models are audited', function (Model $subject) {
    expect(Activity::query()->forSubject($subject)->forEvent('created')->exists())->toBeTrue();
})->with([
    'marketplace account' => fn () => catalogAccount(),
    'product cost' => fn () => ProductCost::create(['product_id' => catalogProduct()->id, 'cost' => '1.00', 'effective_from' => '2026-01-01']),
    'listing' => fn () => Listing::create(['product_id' => catalogProduct()->id, 'marketplace_account_id' => catalogAccount()->id, 'listing_code' => 'MLB1']),
    'marketplace fee' => fn () => MarketplaceFee::create(['marketplace_account_id' => catalogAccount()->id, 'commission_rate' => '0.1', 'effective_from' => '2026-01-01']),
]);

test('attaching a kit component is audited on the pivot', function () {
    $kit = catalogProduct(['is_kit' => true]);
    $component = catalogProduct();

    $kit->components()->attach($component->id, ['quantity' => 4]);

    $pivot = ProductComponent::query()->sole();
    $activity = Activity::query()->forSubject($pivot)->forEvent('created')->sole();

    expect($activity->attribute_changes['attributes'])->toMatchArray([
        'kit_product_id' => $kit->id,
        'component_product_id' => $component->id,
        'quantity' => 4,
    ]);
});
