<?php

use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Models\Product;

/**
 * Unlinked item of the account sold on 15/03/2026 through the given listing code.
 */
function importedPendingItem(MarketplaceAccount $account, string $listingCode): OrderItem
{
    $order = Order::factory()->forAccount($account)->create(['sold_at' => '2026-03-15']);

    return OrderItem::factory()->for($order)->unlinked()->create([
        'external_listing_code' => $listingCode,
        'quantity' => 1,
        'unit_price' => '100.00',
        'gross_amount' => '100.00',
        'net_amount' => '80.00',
    ]);
}

beforeEach(function () {
    PricingParameter::factory()->create(['competence_month' => '2026-03-01', 'tax_rate' => '0.0600']);
});

test('creating a listing links the matching pending items', function () {
    $account = MarketplaceAccount::factory()->create();
    $product = Product::factory()->create(['replacement_cost' => '30.00', 'packaging_cost' => '2.00']);
    $matching = importedPendingItem($account, 'MLB200');
    $otherCode = importedPendingItem($account, 'MLB999');

    $listing = Listing::factory()->for($product)->for($account)->create(['listing_code' => 'MLB200']);

    expect($matching->fresh())
        ->product_id->toBe($product->id)
        ->listing_id->toBe($listing->id)
        ->contribution_margin->not->toBeNull()
        ->and($otherCode->fresh()->product_id)->toBeNull();
});

test('changing the listing code links the items of the new code', function () {
    $account = MarketplaceAccount::factory()->create();
    $listing = Listing::factory()->for($account)->create(['listing_code' => 'MLB300']);
    $item = importedPendingItem($account, 'MLB301');

    $listing->update(['listing_code' => 'MLB301']);

    expect($item->fresh()->listing_id)->toBe($listing->id);
});
