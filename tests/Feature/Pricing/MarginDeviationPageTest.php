<?php

use App\Livewire\Pricing\MarginDeviation;
use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\User;
use App\Services\Pricing\MarginDeviation as ListingMarginDeviation;
use App\Services\Pricing\SuggestedPrice;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function deviationPage(): Testable
{
    return Livewire::actingAs(User::factory()->financeiro()->create())
        ->withQueryParams(['competence' => '2026-03'])
        ->test(MarginDeviation::class);
}

/**
 * Listing of a product costing 40,00 (38 + 2 of packaging) at the given price.
 */
function listingAt(MarketplaceAccount $account, string $price, string $sku): Listing
{
    return Listing::factory()->for($account)->create([
        'product_id' => Product::factory()->create(['sku' => $sku, 'replacement_cost' => '38.00', 'packaging_cost' => '2.00']),
        'current_price' => $price,
    ]);
}

/**
 * @return list<string|null>
 */
function deviationsOf(Testable $component): array
{
    return $component->instance()->rows->getCollection()
        ->map(fn (ListingMarginDeviation $row): ?string => $row->deviation)
        ->all();
}

beforeEach(function () {
    PricingParameter::factory()->create([
        'competence_month' => '2026-03-01',
        'fixed_expense_rate' => '0.1000',
        'tax_rate' => '0.1000',
        'other_variable_expense_rate' => '0.0500',
        'target_margin_rate' => '0.1500',
    ]);

    $this->account = MarketplaceAccount::factory()->create();
    MarketplaceFee::factory()->for($this->account)->create(['commission_rate' => '0.1600', 'effective_from' => '2026-01-01']);

    $this->above = listingAt($this->account, '100.00', 'ACIMA-1');
    $this->below = listingAt($this->account, '80.00', 'ABAIXO-1');
    $this->farBelow = listingAt($this->account, '60.00', 'ABAIXO-2');
});

test('lists every listing with its real margin and deviation, worst first', function () {
    $component = deviationPage()
        ->assertSee(['ACIMA-1', 'ABAIXO-1', 'ABAIXO-2', '19,00%', '4,00%', '-6,00%'])
        ->assertSeeHtml('data-test="below-target-'.$this->below->id.'"')
        ->assertDontSeeHtml('data-test="below-target-'.$this->above->id.'"');

    expect(deviationsOf($component))->toBe(['-0.2267', '-0.0600', '0.0400']);
});

test('"somente abaixo da meta" keeps only negative deviations', function () {
    $component = deviationPage()->set('onlyBelowTarget', true)->assertDontSee('ACIMA-1');

    expect(deviationsOf($component))->toBe(['-0.2267', '-0.0600']);
});

test('sorts by deviation in both directions', function () {
    $component = deviationPage()->set('sort', ['column' => 'deviation', 'direction' => 'desc']);

    expect(deviationsOf($component))->toBe(['0.0400', '-0.0600', '-0.2267']);

    $component->set('sort', ['column' => 'deviation', 'direction' => 'asc']);

    expect(deviationsOf($component))->toBe(['-0.2267', '-0.0600', '0.0400']);
});

test('a listing whose account has no fee shows a warning on its row without breaking the list', function () {
    $withoutFee = listingAt(MarketplaceAccount::factory()->create(), '90.00', 'SEM-TAXA');

    $component = deviationPage()
        ->assertSee(['SEM-TAXA', SuggestedPrice::MISSING_FEE_MESSAGE, 'ACIMA-1'])
        ->assertSeeHtml('data-test="row-warning-'.$withoutFee->id.'"');

    expect(deviationsOf($component))->toBe(['-0.2267', '-0.0600', '0.0400', null]);
});

test('a competence without parameters shows a warning on every row', function () {
    deviationPage()
        ->set('competence', '2026-04')
        ->assertSee(['ACIMA-1', SuggestedPrice::MISSING_PARAMETERS_MESSAGE])
        ->assertDontSee('-6,00%');
});

test('filters by account and searches by product', function () {
    $otherAccount = MarketplaceAccount::factory()->create();
    listingAt($otherAccount, '100.00', 'OUTRA-CONTA');

    deviationPage()
        ->set('account', 'account:'.$otherAccount->id)
        ->assertSee('OUTRA-CONTA')
        ->assertDontSee('ACIMA-1');

    deviationPage()
        ->set('search', 'abaixo')
        ->assertSee(['ABAIXO-1', 'ABAIXO-2'])
        ->assertDontSee(['ACIMA-1', 'OUTRA-CONTA']);
});

test('listings without current price are left out', function () {
    Listing::factory()->for($this->account)->create([
        'product_id' => Product::factory()->create(['sku' => 'SEM-PRECO']),
        'current_price' => null,
    ]);

    deviationPage()->assertDontSee('SEM-PRECO');
});

test('operacional receives 403 on the deviation page', function () {
    $operacional = User::factory()->operacional()->create();

    $this->actingAs($operacional)
        ->get(route('pricing.deviation'))
        ->assertForbidden();

    Livewire::actingAs($operacional)
        ->test(MarginDeviation::class)
        ->assertForbidden();
});

test('financeiro opens the deviation page', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('pricing.deviation'))
        ->assertOk()
        ->assertSee('Desvio de margem');
});
