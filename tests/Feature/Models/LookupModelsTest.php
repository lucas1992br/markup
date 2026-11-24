<?php

use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\OrderStatus;
use App\Models\ReconciliationStatus;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

test('fromSlug returns the seeded record', function (string $model, string $slug, string $name) {
    $lookup = $model::fromSlug($slug);

    expect($lookup)->toBeInstanceOf($model)
        ->and($lookup->slug)->toBe($slug)
        ->and($lookup->name)->toBe($name);
})->with([
    'marketplace' => [Marketplace::class, Marketplace::MERCADO_LIVRE, 'Mercado Livre'],
    'order status' => [OrderStatus::class, OrderStatus::CANCELED, 'Cancelado'],
    'reconciliation status' => [ReconciliationStatus::class, ReconciliationStatus::NOT_CREDITED, 'Não creditado'],
    'import type' => [ImportType::class, ImportType::ORDERS, 'Pedidos'],
    'import status' => [ImportStatus::class, ImportStatus::COMPLETED_WITH_ERRORS, 'Concluída com erros'],
    'expense category' => [ExpenseCategory::class, ExpenseCategory::PRO_LABORE, 'Pró-labore'],
]);

test('fromSlug caches the record in memory', function () {
    $first = OrderStatus::fromSlug(OrderStatus::PAID);

    DB::enableQueryLog();
    $second = OrderStatus::fromSlug(OrderStatus::PAID);

    expect($second)->toBe($first)
        ->and(DB::getQueryLog())->toBeEmpty();
});

test('fromSlug keeps a separate cache per lookup model', function () {
    expect(ImportStatus::fromSlug('pendente'))->toBeInstanceOf(ImportStatus::class)
        ->and(ReconciliationStatus::fromSlug('pendente'))->toBeInstanceOf(ReconciliationStatus::class);
});

test('fromSlug with an unknown slug throws', function (string $model) {
    $model::fromSlug('inexistente');
})->with([
    Marketplace::class,
    OrderStatus::class,
    ReconciliationStatus::class,
    ImportType::class,
    ImportStatus::class,
    ExpenseCategory::class,
])->throws(ModelNotFoundException::class);

test('slug constants match the seeded slugs', function (string $model, array $constants) {
    expect($model::query()->orderBy('id')->pluck('slug')->all())->toBe($constants);
})->with([
    'marketplaces' => [Marketplace::class, [Marketplace::MERCADO_LIVRE, Marketplace::SHOPEE, Marketplace::TIKTOK_SHOP]],
    'order statuses' => [OrderStatus::class, [OrderStatus::PAID, OrderStatus::SHIPPED, OrderStatus::DELIVERED, OrderStatus::CANCELED, OrderStatus::RETURNED]],
    'reconciliation statuses' => [ReconciliationStatus::class, [ReconciliationStatus::PENDING, ReconciliationStatus::RECONCILED, ReconciliationStatus::DIVERGENT, ReconciliationStatus::NOT_CREDITED]],
    'import types' => [ImportType::class, [ImportType::ORDERS, ImportType::PAYOUTS]],
    'import statuses' => [ImportStatus::class, [ImportStatus::PENDING, ImportStatus::PROCESSING, ImportStatus::COMPLETED, ImportStatus::COMPLETED_WITH_ERRORS, ImportStatus::FAILED]],
    'expense categories' => [ExpenseCategory::class, [ExpenseCategory::RENT, ExpenseCategory::SALARIES, ExpenseCategory::PRO_LABORE, ExpenseCategory::ACCOUNTING, ExpenseCategory::SOFTWARE_SUBSCRIPTIONS, ExpenseCategory::OTHER]],
]);

test('marketplace loads its accounts', function () {
    $marketplace = Marketplace::fromSlug(Marketplace::SHOPEE);
    $account = MarketplaceAccount::forceCreate(['marketplace_id' => $marketplace->id, 'store_name' => 'Loja Shopee']);

    expect($marketplace->marketplaceAccounts()->pluck('id')->all())->toBe([$account->id]);
});

test('expense category loads its fixed expenses', function () {
    $category = ExpenseCategory::fromSlug(ExpenseCategory::RENT);
    $expense = FixedExpense::forceCreate([
        'competence_month' => '2026-11-01',
        'expense_category_id' => $category->id,
        'description' => 'Aluguel do galpão',
        'amount' => '3500.00',
    ]);

    expect($category->fixedExpenses()->pluck('id')->all())->toBe([$expense->id]);
});
