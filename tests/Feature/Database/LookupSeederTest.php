<?php

use App\Models\ExpenseCategory;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\Marketplace;
use App\Models\OrderStatus;
use App\Models\ReconciliationStatus;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\ImportStatusSeeder;
use Database\Seeders\ImportTypeSeeder;
use Database\Seeders\MarketplaceSeeder;
use Database\Seeders\OrderStatusSeeder;
use Database\Seeders\ReconciliationStatusSeeder;

beforeEach(function () {
    $lookupSeeders = [
        MarketplaceSeeder::class,
        OrderStatusSeeder::class,
        ReconciliationStatusSeeder::class,
        ImportTypeSeeder::class,
        ImportStatusSeeder::class,
        ExpenseCategorySeeder::class,
    ];

    $this->seed($lookupSeeders);
    $this->seed($lookupSeeders);
});

test('running the lookup seeders twice keeps exact counts', function (string $model, array $slugs) {
    expect($model::query()->orderBy('id')->pluck('slug')->all())->toBe($slugs);
})->with([
    'marketplaces' => [Marketplace::class, ['mercado_livre', 'shopee', 'tiktok_shop']],
    'order statuses' => [OrderStatus::class, ['pago', 'enviado', 'entregue', 'cancelado', 'devolvido']],
    'reconciliation statuses' => [ReconciliationStatus::class, ['pendente', 'conciliado', 'divergente', 'nao_creditado']],
    'import types' => [ImportType::class, ['pedidos', 'repasses']],
    'import statuses' => [ImportStatus::class, ['pendente', 'processando', 'concluida', 'concluida_com_erros', 'falhou']],
    'expense categories' => [ExpenseCategory::class, ['aluguel', 'salarios', 'pro_labore', 'contabilidade', 'software_assinaturas', 'outros']],
]);

test('only cancelado and devolvido do not generate revenue', function () {
    expect(OrderStatus::query()->where('generates_revenue', false)->orderBy('id')->pluck('slug')->all())
        ->toBe(['cancelado', 'devolvido']);
});

test('lookup flags follow the seed definitions', function () {
    expect(ImportType::query()->orderBy('id')->pluck('is_active', 'slug')->all())->toBe(['pedidos' => true, 'repasses' => false])
        ->and(ImportStatus::query()->where('is_final', true)->orderBy('id')->pluck('slug')->all())->toBe(['concluida', 'concluida_com_erros', 'falhou'])
        ->and(ExpenseCategory::query()->orderBy('id')->pluck('name')->all())->toBe(['Aluguel', 'Salários', 'Pró-labore', 'Contabilidade', 'Software/Assinaturas', 'Outros']);
});
