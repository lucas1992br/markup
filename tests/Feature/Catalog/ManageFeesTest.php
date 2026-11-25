<?php

use App\Livewire\Catalog\Fees\Index;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $fields
 */
function submitFeeForm(MarketplaceAccount $account, array $fields = []): Testable
{
    $component = Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->call('create')
        ->assertSet('feeModal', true)
        ->set('form.marketplace_account_id', $account->id);

    foreach ([
        'commission_percent' => '16',
        'fixed_fee' => '4,00',
        'average_shipping' => '12.50',
        'effective_from' => '2026-01-01',
        ...$fields,
    ] as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component->call('save');
}

test('financeiro creates a 16% fee stored as the 0.1600 fraction', function () {
    $account = MarketplaceAccount::factory()->create();

    submitFeeForm($account)
        ->assertHasNoErrors()
        ->assertSet('feeModal', false)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['type'] === 'success' && $params['title'] === 'Taxa cadastrada.');

    $fee = MarketplaceFee::query()->where('marketplace_account_id', $account->id)->sole();

    expect($fee->commission_rate)->toBe('0.1600')
        ->and($fee->fixed_fee)->toBe('4.00')
        ->and($fee->average_shipping)->toBe('12.50')
        ->and($fee->effective_from->toDateString())->toBe('2026-01-01');
});

test('commission outside 0–100 is rejected', function (string $commission) {
    $account = MarketplaceAccount::factory()->create();

    submitFeeForm($account, ['commission_percent' => $commission])
        ->assertHasErrors('form.commission_percent')
        ->assertSet('feeModal', true);

    expect(MarketplaceFee::query()->count())->toBe(0);
})->with(['120', '-1']);

test('negative monetary values are rejected', function () {
    $account = MarketplaceAccount::factory()->create();

    submitFeeForm($account, ['fixed_fee' => '-1', 'average_shipping' => '-0,50'])
        ->assertHasErrors(['form.fixed_fee' => 'min', 'form.average_shipping' => 'min']);

    expect(MarketplaceFee::query()->count())->toBe(0);
});

test('same effective date on the same account fails with a friendly message', function () {
    $account = MarketplaceAccount::factory()->create();
    MarketplaceFee::factory()->for($account)->create(['effective_from' => '2026-01-01']);

    submitFeeForm($account, ['effective_from' => '2026-01-01'])
        ->assertHasErrors(['form.effective_from' => 'unique'])
        ->assertSee('Já existe uma taxa desta conta vigente a partir desta data');

    expect($account->fees()->count())->toBe(1);
});

test('same effective date on another account passes', function () {
    MarketplaceFee::factory()->create(['effective_from' => '2026-01-01']);
    $account = MarketplaceAccount::factory()->create();

    submitFeeForm($account, ['effective_from' => '2026-01-01'])->assertHasNoErrors();

    expect($account->fees()->count())->toBe(1);
});

test('editing a fee keeps its own effective date and converts the commission', function () {
    $fee = MarketplaceFee::factory()->create(['commission_rate' => '0.1450', 'effective_from' => '2026-02-01']);

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->call('edit', $fee->id)
        ->assertSet('form.commission_percent', '14.5')
        ->set('form.commission_percent', '18,25')
        ->call('save')
        ->assertHasNoErrors();

    expect($fee->refresh()->commission_rate)->toBe('0.1825')
        ->and($fee->effective_from->toDateString())->toBe('2026-02-01');
});

test('the list shows the account history and highlights the fee in force', function () {
    $account = MarketplaceAccount::factory()->create();
    $old = MarketplaceFee::factory()->for($account)->create(['effective_from' => today()->subYear()->toDateString()]);
    $current = MarketplaceFee::factory()->for($account)->create(['effective_from' => today()->subMonth()->toDateString(), 'commission_rate' => '0.1600']);
    $future = MarketplaceFee::factory()->for($account)->create(['effective_from' => today()->addMonth()->toDateString()]);

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->set('account', $account->id)
        ->assertSee(['Vigente', 'Histórico', 'Futura', '16,00%'])
        ->assertSeeHtml("current-fee-{$current->id}")
        ->assertDontSeeHtml("current-fee-{$old->id}")
        ->assertDontSeeHtml("current-fee-{$future->id}");
});

test('a fee is deleted after confirmation', function () {
    $fee = MarketplaceFee::factory()->create();

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->test(Index::class)
        ->call('confirmDelete', $fee->id)
        ->assertDispatched('ts-ui:dialog')
        ->call('delete', $fee->id)
        ->assertDispatched('ts-ui:toast', fn (string $name, array $params): bool => $params['title'] === 'Taxa excluída.');

    expect($fee->fresh())->toBeNull();
});

test('operacional receives 403 on the fees page', function () {
    $operacional = User::factory()->operacional()->create();

    $this->actingAs($operacional)
        ->get(route('catalog.fees.index'))
        ->assertForbidden();

    Livewire::actingAs($operacional)
        ->test(Index::class)
        ->assertForbidden();
});

test('financeiro opens the fees page', function () {
    $this->actingAs(User::factory()->financeiro()->create())
        ->get(route('catalog.fees.index'))
        ->assertOk()
        ->assertSeeLivewire(Index::class);
});
