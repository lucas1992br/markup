<?php

use App\Imports\Contracts\MarketplaceImporter;
use App\Imports\ImporterRegistry;
use App\Imports\MercadoLivre\MercadoLivreOrderImporter;
use App\Imports\Shopee\ShopeeOrderImporter;
use App\Jobs\ProcessOrderImport;
use App\Livewire\Dashboard;
use App\Livewire\Pricing\Simulator;
use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\Listing;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\PricingParameter;
use App\Models\Product;
use App\Models\ProductCost;
use App\Models\User;
use App\Services\Catalog\UnlinkedSkuGroups;
use App\Services\Costs\ProductCostResolver;
use App\Services\Pricing\MarginDeviation;
use App\Services\Pricing\MarginDeviationCalculator;
use App\Services\Pricing\MarketplaceFeeResolver;
use App\Services\Pricing\PricingParameterService;
use App\Services\Pricing\SuggestedPriceCalculator;
use App\Services\Profitability\AccountProfitability;
use App\Services\Profitability\DashboardMetrics;
use App\Services\Profitability\ProfitabilityReport;
use App\Support\Decimal;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * "Mês da cliente" (Workflows 5 and 7): the store accounts, catalog, fees, expenses and pricing
 * parameters are registered, the real (anonymized) marketplace reports are imported by the job, the
 * pending SKUs are linked, and the report, dashboard, simulator and margin deviation are checked.
 *
 * The whole month is built once (importing and linking ~900 real orders is the slow part), so the
 * acceptance criteria are checked in sequence inside a single test.
 */

/** Competences covered by the real reports (Mercado Livre: 2025-11; Shopee: 2026-08 to 2026-10). */
const ACCEPTANCE_COMPETENCES = ['2025-11', '2026-08', '2026-09', '2026-10'];

/** Competence used by the simulator, the deviation and the dashboard. */
const ACCEPTANCE_PRICING_COMPETENCE = '2026-10';

beforeEach(function () {
    Storage::fake('local');

    app()->instance(ImporterRegistry::class, new ImporterRegistry([new MercadoLivreOrderImporter, new ShopeeOrderImporter]));
});

/**
 * Absolute path of the real (anonymized) report of the marketplace.
 */
function acceptanceFixturePath(string $marketplaceSlug): string
{
    return base_path(match ($marketplaceSlug) {
        Marketplace::MERCADO_LIVRE => 'tests/fixtures/imports/mercado_livre/mercado-livre-vendas.xlsx',
        Marketplace::SHOPEE => 'tests/fixtures/imports/shopee/shopee-vendas.xlsx',
    });
}

/**
 * Register the store month: the three accounts with their fees, the catalog (one product with cost
 * history and one kit), recurring expenses and the pricing parameters of every competence.
 *
 * @return array{accounts: array<string, MarketplaceAccount>, products: list<Product>}
 */
function acceptanceRegisterStore(): array
{
    $fees = [
        Marketplace::MERCADO_LIVRE => ['store_name' => 'Loja Mercado Livre', 'commission_rate' => '0.1600', 'fixed_fee' => '6.00', 'average_shipping' => '12.00'],
        Marketplace::SHOPEE => ['store_name' => 'Loja Shopee', 'commission_rate' => '0.2000', 'fixed_fee' => '4.00', 'average_shipping' => '0.00'],
        Marketplace::TIKTOK_SHOP => ['store_name' => 'Loja TikTok Shop', 'commission_rate' => '0.1200', 'fixed_fee' => '2.00', 'average_shipping' => '8.00'],
    ];
    $accounts = [];

    foreach ($fees as $slug => $fee) {
        $accounts[$slug] = MarketplaceAccount::factory()->forMarketplace($slug)->create(['store_name' => $fee['store_name']]);

        MarketplaceFee::factory()->for($accounts[$slug])->create([
            'commission_rate' => $fee['commission_rate'],
            'fixed_fee' => $fee['fixed_fee'],
            'average_shipping' => $fee['average_shipping'],
            'effective_from' => '2025-01-01',
        ]);
    }

    $fork = Product::factory()->create(['sku' => 'GARFO-12', 'replacement_cost' => '8.00', 'packaging_cost' => '1.00']);
    ProductCost::factory()->for($fork)->create(['cost' => '6.00', 'effective_from' => '2025-01-01']);
    ProductCost::factory()->for($fork)->create(['cost' => '8.00', 'effective_from' => '2026-06-01']);

    $spoon = Product::factory()->create(['sku' => 'COLHER-12', 'replacement_cost' => '5.00', 'packaging_cost' => '0.50']);
    $spatula = Product::factory()->create(['sku' => 'ESPATULA-6', 'replacement_cost' => '12.00', 'packaging_cost' => '1.50']);

    $kit = Product::factory()->kit(0)->create(['sku' => 'KIT-TALHERES', 'replacement_cost' => '0.00', 'packaging_cost' => '2.00']);
    $kit->components()->attach([$spoon->id => ['quantity' => 2], $spatula->id => ['quantity' => 1]]);

    foreach (ACCEPTANCE_COMPETENCES as $competence) {
        FixedExpense::factory()->create([
            'competence_month' => "{$competence}-01",
            'expense_category_id' => ExpenseCategory::fromSlug(ExpenseCategory::RENT)->id,
            'description' => 'Aluguel do galpão',
            'amount' => '2500.00',
            'is_recurring' => true,
        ]);

        app(PricingParameterService::class)->save(CarbonImmutable::parse("{$competence}-01"), [
            'is_fixed_expense_rate_manual' => true,
            'manual_fixed_expense_percent' => '10',
            'tax_percent' => '6',
            'other_variable_expense_percent' => '2',
            'target_margin_percent' => '15',
        ]);
    }

    return ['accounts' => $accounts, 'products' => [$fork, $spoon, $spatula, $kit]];
}

/**
 * Upload the spreadsheet for the account and run the import job.
 */
function acceptanceImport(MarketplaceAccount $account, string $path): Import
{
    $import = Import::factory()->create(['marketplace_account_id' => $account->id]);

    $import->update(['file_path' => "imports/{$import->id}.xlsx"]);
    Storage::disk('local')->put($import->file_path, file_get_contents($path));

    ProcessOrderImport::dispatchSync($import);

    return $import->fresh(['importStatus']);
}

/**
 * Link every pending SKU group to one of the products, in turns.
 *
 * @param  list<Product>  $products
 */
function acceptanceLinkPendingGroups(array $products): void
{
    $groups = app(UnlinkedSkuGroups::class);

    foreach ($groups->query()->orderBy('external_listing_code')->get()->values() as $index => $group) {
        $groups->link(
            $products[$index % count($products)]->id,
            (int) $group->marketplace_account_id,
            (string) $group->external_listing_code,
            $group->external_sku,
            (string) $group->external_variation,
        );
    }
}

/**
 * Gross and net totals of the spreadsheet as read by the importer: of every order, and of the orders
 * that generate revenue (the ones the profitability report adds up).
 *
 * @return array{gross: string, net: string, revenueGross: string, revenueNet: string}
 */
function acceptanceSpreadsheetTotals(MarketplaceImporter $importer, string $path): array
{
    $revenueSlugs = OrderStatus::query()->where('generates_revenue', true)->pluck('slug')->all();
    $totals = ['gross' => '0.00', 'net' => '0.00', 'revenueGross' => '0.00', 'revenueNet' => '0.00'];

    foreach ($importer->parse($path) as $row) {
        expect($row->failed())->toBeFalse();

        $totals['gross'] = Decimal::money(Decimal::add($totals['gross'], $row->order->grossAmount));
        $totals['net'] = Decimal::money(Decimal::add($totals['net'], $row->order->expectedNetAmount));

        if (in_array($row->order->statusSlug, $revenueSlugs, true)) {
            $totals['revenueGross'] = Decimal::money(Decimal::add($totals['revenueGross'], $row->order->grossAmount));
            $totals['revenueNet'] = Decimal::money(Decimal::add($totals['revenueNet'], $row->order->expectedNetAmount));
        }
    }

    return $totals;
}

/**
 * Suggested price of the product in the account for the pricing competence.
 */
function acceptanceSuggestedPrice(Product $product, MarketplaceAccount $account): ?string
{
    $competence = CarbonImmutable::parse(ACCEPTANCE_PRICING_COMPETENCE.'-01');
    $costs = app(ProductCostResolver::class);

    return app(SuggestedPriceCalculator::class)->forAccount(
        $costs->currentCost($product->load('components')),
        $costs->packagingCost($product),
        PricingParameter::findForCompetence($competence),
        app(MarketplaceFeeResolver::class)->forAccount($account, $competence->endOfMonth()),
    )->price;
}

test('customer month: imported reports, linked pendencies, report, dashboard, simulator and deviation', function () {
    ['accounts' => $accounts, 'products' => $products] = acceptanceRegisterStore();
    [$fork] = $products;

    $imports = [
        Marketplace::MERCADO_LIVRE => acceptanceImport($accounts[Marketplace::MERCADO_LIVRE], acceptanceFixturePath(Marketplace::MERCADO_LIVRE)),
        Marketplace::SHOPEE => acceptanceImport($accounts[Marketplace::SHOPEE], acceptanceFixturePath(Marketplace::SHOPEE)),
    ];

    expect($imports[Marketplace::MERCADO_LIVRE])->importStatus->slug->toBe(ImportStatus::COMPLETED)->ok_rows->toBe(602)->error_rows->toBe(0)
        ->and($imports[Marketplace::SHOPEE])->importStatus->slug->toBe(ImportStatus::COMPLETED)->ok_rows->toBe(315)->error_rows->toBe(0)
        ->and(app(UnlinkedSkuGroups::class)->count())->toBeGreaterThan(0);

    acceptanceLinkPendingGroups($products);

    // Every linked item has MC; no linked item without a cost snapshot.
    expect(app(UnlinkedSkuGroups::class)->count())->toBe(0)
        ->and(OrderItem::query()->whereNull('product_id')->count())->toBe(0)
        ->and(OrderItem::query()->linked()->count())->toBe(OrderItem::count())->toBeGreaterThanOrEqual(Order::count())
        ->and(OrderItem::query()->linked()->whereNull('contribution_margin')->count())->toBe(0)
        ->and(OrderItem::query()->linked()->whereNull('tax_amount')->count())->toBe(0)
        ->and(OrderItem::query()->linked()->where(fn (Builder $query) => $query->whereNull('unit_cost')->orWhereNull('packaging_cost'))->count())->toBe(0);

    $forkCostsBySaleMonth = OrderItem::query()
        ->where('product_id', $fork->id)
        ->with('order')
        ->get()
        ->groupBy(fn (OrderItem $item): string => $item->order->sold_at->format('Y-m'))
        ->map(fn ($items): array => $items->pluck('unit_cost')->unique()->values()->all());

    expect($forkCostsBySaleMonth->get('2025-11'))->toBe(['6.00'])
        ->and($forkCostsBySaleMonth->get('2026-10'))->toBe(['8.00']);

    // Gross and net totals per account in the report = totals of the spreadsheets.
    $from = CarbonImmutable::parse('2025-11-01');
    $to = CarbonImmutable::parse('2026-10-31');
    $report = app(ProfitabilityReport::class);
    $accountTotals = $report->accountTotals($from, $to)->keyBy(fn (AccountProfitability $line): int => $line->accountId);
    $spreadsheets = [
        Marketplace::MERCADO_LIVRE => acceptanceSpreadsheetTotals(new MercadoLivreOrderImporter, acceptanceFixturePath(Marketplace::MERCADO_LIVRE)),
        Marketplace::SHOPEE => acceptanceSpreadsheetTotals(new ShopeeOrderImporter, acceptanceFixturePath(Marketplace::SHOPEE)),
    ];

    expect($spreadsheets[Marketplace::MERCADO_LIVRE])->gross->toBe('25412.43')->net->toBe('17564.89')
        ->and($spreadsheets[Marketplace::SHOPEE])->gross->toBe('4401.89')->net->toBe('4324.42')
        ->and($accountTotals)->toHaveCount(2)
        ->and($accountTotals->has($accounts[Marketplace::TIKTOK_SHOP]->id))->toBeFalse();

    foreach ($spreadsheets as $slug => $spreadsheet) {
        $orders = Order::query()->where('marketplace_account_id', $accounts[$slug]->id);

        expect(Decimal::money((string) (clone $orders)->sum('gross_amount')))->toBe($spreadsheet['gross'])
            ->and(Decimal::money((string) (clone $orders)->sum('expected_net_amount')))->toBe($spreadsheet['net'])
            ->and($accountTotals[$accounts[$slug]->id])
            ->ordersCount->toBe((clone $orders)->count())
            ->grossAmount->toBe($spreadsheet['revenueGross'])
            ->netAmount->toBe($spreadsheet['revenueNet']);
    }

    expect($report->totals($from, $to))
        ->grossAmount->toBe(Decimal::money(Decimal::add($spreadsheets[Marketplace::MERCADO_LIVRE]['revenueGross'], $spreadsheets[Marketplace::SHOPEE]['revenueGross'])))
        ->netAmount->toBe(Decimal::money(Decimal::add($spreadsheets[Marketplace::MERCADO_LIVRE]['revenueNet'], $spreadsheets[Marketplace::SHOPEE]['revenueNet'])))
        ->and($report->pending($from, $to))->unlinkedItemsCount->toBe(0)->awaitingParametersItemsCount->toBe(0)
        ->and($report->bySku($from, $to)->pluck('sku')->sort()->values()->all())->toBe(['COLHER-12', 'ESPATULA-6', 'GARFO-12', 'KIT-TALHERES']);

    // The simulator suggests a price for every product in every account.
    $simulator = Livewire::actingAs(User::factory()->financeiro()->create())
        ->withQueryParams(['competence' => ACCEPTANCE_PRICING_COMPETENCE])
        ->test(Simulator::class);

    foreach ($products as $product) {
        $simulator->set('product', $product->id);

        $pricesByAccount = collect($simulator->instance()->accountPrices)
            ->mapWithKeys(fn (array $row): array => [$row['account']->id => $row['suggestedPrice']->price]);

        expect($pricesByAccount)->toHaveCount(count($accounts));

        foreach ($accounts as $account) {
            expect($pricesByAccount[$account->id])->not->toBeNull()->toBe(acceptanceSuggestedPrice($product, $account));
        }
    }

    // The deviation identifies the listings priced below the target margin: the fork listings are
    // priced at their own cost, every other listing one real above its suggested price.
    $belowTargetIds = [];

    foreach (Listing::query()->with(['product.components', 'marketplaceAccount'])->get() as $listing) {
        $isBelowTarget = $listing->product_id === $fork->id;
        $costs = app(ProductCostResolver::class);

        $listing->update(['current_price' => $isBelowTarget
            ? Decimal::money(Decimal::add($costs->currentCost($listing->product), $costs->packagingCost($listing->product)))
            : Decimal::money(Decimal::add((string) acceptanceSuggestedPrice($listing->product, $listing->marketplaceAccount), '1.00')),
        ]);

        if ($isBelowTarget) {
            $belowTargetIds[] = $listing->id;
        }
    }

    $competence = CarbonImmutable::parse(ACCEPTANCE_PRICING_COMPETENCE.'-01');
    $deviations = app(MarginDeviationCalculator::class)->forListings(
        Listing::query()->with(['product.components', 'marketplaceAccount'])->get(),
        $competence,
    );

    expect($belowTargetIds)->not->toBeEmpty()
        ->and($deviations)->toHaveCount(Listing::count())
        ->and($deviations->reject(fn (MarginDeviation $deviation): bool => $deviation->isAvailable()))->toBeEmpty()
        ->and($deviations->filter(fn (MarginDeviation $deviation): bool => $deviation->isBelowTarget())
            ->map(fn (MarginDeviation $deviation): int => $deviation->listing->id)
            ->sort()->values()->all())->toBe(collect($belowTargetIds)->sort()->values()->all());

    // The dashboard of the month shows the report totals with nothing pending.
    $monthTotals = $report->totals($competence, $competence->endOfMonth());

    expect(app(DashboardMetrics::class)->forMonth($competence))
        ->grossAmount->toBe($monthTotals->grossAmount)
        ->netAmount->toBe($monthTotals->netAmount)
        ->contributionMarginTotal->toBe($monthTotals->contributionMarginTotal)
        ->unlinkedGroupsCount->toBe(0)
        ->productsBelowTargetCount->toBe(1)
        ->topSkus->not->toBeEmpty();

    Livewire::actingAs(User::factory()->financeiro()->create())
        ->withQueryParams(['competence' => ACCEPTANCE_PRICING_COMPETENCE])
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee([Format::money($monthTotals->grossAmount), Format::money($monthTotals->netAmount), 'GARFO-12']);
});
