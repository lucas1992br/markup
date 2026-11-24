<?php

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\ReportFiltersFixture;

test('filters default to the current month and to all accounts', function () {
    $this->travelTo('2026-11-17 10:00:00');

    Livewire::test(ReportFiltersFixture::class)
        ->assertSet('competence', '2026-11')
        ->assertSet('period', ['2026-11-01', '2026-11-30'])
        ->assertSet('account', AccountFilter::ALL)
        ->assertSeeHtml("\$wire.entangle('competence').live")
        ->assertSeeHtml("\$wire.entangle('period').live")
        ->assertSeeHtml("\$wire.entangle('account').live")
        ->set('competence', '2026-10')
        ->assertSet('competence', '2026-10');
});

test('account options list "Todas", whole marketplaces and only active accounts by default', function () {
    $active = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create(['store_name' => 'Loja Ativa']);
    MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->inactive()->create(['store_name' => 'Loja Inativa']);
    MarketplaceAccount::factory()->forMarketplace(Marketplace::TIKTOK_SHOP)->inactive()->create(['store_name' => 'Só Inativa']);

    $shopee = Marketplace::fromSlug(Marketplace::SHOPEE);

    expect(AccountFilter::options())->toBe([
        ['label' => 'Todas as contas', 'value' => AccountFilter::ALL],
        ['label' => $shopee->name, 'value' => [
            ['label' => 'Todas — '.$shopee->name, 'value' => 'marketplace:'.$shopee->id],
            ['label' => 'Loja Ativa', 'value' => 'account:'.$active->id],
        ]],
    ]);

    expect(json_encode(AccountFilter::options(onlyActive: false), JSON_UNESCAPED_UNICODE))
        ->toContain('Loja Inativa')
        ->toContain('Só Inativa');
});

test('account selection resolves to all, a whole marketplace or a single account', function () {
    $shopeeAccounts = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->count(2)->create();
    $tiktokAccount = MarketplaceAccount::factory()->forMarketplace(Marketplace::TIKTOK_SHOP)->create();
    $shopeeId = Marketplace::fromSlug(Marketplace::SHOPEE)->id;

    expect(AccountFilter::accountIds(AccountFilter::ALL))->toBeNull()
        ->and(AccountFilter::accountIds('marketplace:'.$shopeeId))->toEqualCanonicalizing($shopeeAccounts->modelKeys())
        ->and(AccountFilter::accountIds('account:'.$tiktokAccount->id))->toBe([$tiktokAccount->id])
        ->and(AccountFilter::accountIds('account:abc'))->toBe([])
        ->and(AccountFilter::accountIds('qualquer'))->toBe([]);

    expect(AccountFilter::apply(MarketplaceAccount::query(), 'marketplace:'.$shopeeId, 'id')->pluck('id')->all())
        ->toEqualCanonicalizing($shopeeAccounts->modelKeys())
        ->and(AccountFilter::apply(MarketplaceAccount::query(), AccountFilter::ALL, 'id')->count())->toBe(3);
});

test('period bounds are inclusive and fall back to the current month when incomplete', function () {
    $this->travelTo('2026-02-10 08:00:00');

    [$start, $end] = PeriodFilter::bounds(['2026-01-31', '2026-01-05']);

    expect($start->toDateTimeString())->toBe('2026-01-05 00:00:00')
        ->and($end->toDateTimeString())->toBe('2026-01-31 23:59:59');

    [$start, $end] = PeriodFilter::bounds(['2026-01-05', null]);

    expect($start->toDateString())->toBe('2026-02-01')
        ->and($end->toDateString())->toBe('2026-02-28');

    expect(PeriodFilter::competenceMonth('2026-07')->toDateString())->toBe('2026-07-01')
        ->and(PeriodFilter::competenceMonth('2026-13')->toDateString())->toBe('2026-02-01');
});
