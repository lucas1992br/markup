<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('migrate:fresh creates every schema and package table', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'marketplaces', 'order_statuses', 'reconciliation_statuses', 'import_types', 'import_statuses', 'expense_categories',
    'users', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'activity_log',
    'marketplace_accounts', 'products', 'product_costs', 'product_components', 'listings', 'marketplace_fees',
    'imports', 'import_errors', 'orders', 'order_items', 'fixed_expenses', 'pricing_parameters',
]);

test('users table has is_active defaulting to true', function () {
    expect(Schema::hasColumn('users', 'is_active'))->toBeTrue();

    DB::table('users')->insert([
        'name' => 'Sem flag',
        'email' => 'sem-flag@example.com',
        'password' => 'secret',
    ]);

    expect(DB::table('users')->where('email', 'sem-flag@example.com')->value('is_active'))->toBeTrue();
    expect(User::factory()->create()->is_active)->toBeTrue();
});

test('lookup tables enforce unique slug and apply column defaults', function () {
    $now = now();

    foreach (['marketplaces', 'order_statuses', 'reconciliation_statuses', 'import_types', 'import_statuses', 'expense_categories'] as $table) {
        DB::table($table)->insert(['name' => "{$table} A", 'slug' => 'duplicado', 'created_at' => $now, 'updated_at' => $now]);

        expect(fn () => DB::transaction(fn () => DB::table($table)->insert(['name' => "{$table} B", 'slug' => 'duplicado'])))
            ->toThrow(UniqueConstraintViolationException::class);
    }

    expect(DB::table('marketplaces')->value('is_active'))->toBeTrue()
        ->and(DB::table('order_statuses')->value('generates_revenue'))->toBeTrue()
        ->and(DB::table('import_types')->value('is_active'))->toBeTrue()
        ->and(DB::table('import_statuses')->value('is_final'))->toBeFalse()
        ->and(DB::table('expense_categories')->value('is_active'))->toBeTrue();

    expect(fn () => DB::transaction(fn () => DB::table('expense_categories')->insert(['name' => 'expense_categories A', 'slug' => 'outro'])))
        ->toThrow(UniqueConstraintViolationException::class);
});

/**
 * Insert a row with timestamps and return its id.
 *
 * @param  array<string, mixed>  $attributes
 */
function schemaInsertRow(string $table, array $attributes): int
{
    return DB::table($table)->insertGetId([...$attributes, 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * Assert that inserting the given row violates a unique constraint.
 *
 * @param  array<string, mixed>  $attributes
 */
function schemaExpectUniqueViolation(string $table, array $attributes): void
{
    expect(fn () => DB::transaction(fn () => schemaInsertRow($table, $attributes)))
        ->toThrow(UniqueConstraintViolationException::class);
}

function schemaCreateMarketplaceAccount(string $storeName = 'Loja'): int
{
    $marketplaceId = DB::table('marketplaces')->where('slug', 'mp')->value('id')
        ?? schemaInsertRow('marketplaces', ['name' => 'MP', 'slug' => 'mp']);

    return schemaInsertRow('marketplace_accounts', ['marketplace_id' => $marketplaceId, 'store_name' => $storeName]);
}

function schemaCreateProduct(string $sku = 'SKU-1'): int
{
    return schemaInsertRow('products', ['sku' => $sku, 'name' => "Produto {$sku}"]);
}

test('products.sku must be unique', function () {
    schemaCreateProduct('SKU-1');

    schemaExpectUniqueViolation('products', ['sku' => 'SKU-1', 'name' => 'Outro']);
});

test('duplicate listing for same account, code and variation fails', function () {
    $accountId = schemaCreateMarketplaceAccount();
    $productId = schemaCreateProduct();
    $listing = ['product_id' => $productId, 'marketplace_account_id' => $accountId, 'listing_code' => 'MLB123'];

    schemaInsertRow('listings', $listing);

    expect(DB::table('listings')->value('variation'))->toBe('');
    schemaExpectUniqueViolation('listings', $listing);

    schemaInsertRow('listings', [...$listing, 'variation' => 'Azul']);
    expect(DB::table('listings')->count())->toBe(2);
});

test('master data composite uniques are enforced', function () {
    $accountId = schemaCreateMarketplaceAccount('Loja A');
    $kitId = schemaCreateProduct('KIT');
    $componentId = schemaCreateProduct('COMP');
    $marketplaceId = DB::table('marketplace_accounts')->value('marketplace_id');

    schemaExpectUniqueViolation('marketplace_accounts', ['marketplace_id' => $marketplaceId, 'store_name' => 'Loja A']);

    schemaInsertRow('product_costs', ['product_id' => $componentId, 'cost' => '10.00', 'effective_from' => '2026-01-01']);
    schemaExpectUniqueViolation('product_costs', ['product_id' => $componentId, 'cost' => '12.00', 'effective_from' => '2026-01-01']);

    schemaInsertRow('product_components', ['kit_product_id' => $kitId, 'component_product_id' => $componentId, 'quantity' => 2]);
    schemaExpectUniqueViolation('product_components', ['kit_product_id' => $kitId, 'component_product_id' => $componentId, 'quantity' => 3]);

    schemaInsertRow('marketplace_fees', ['marketplace_account_id' => $accountId, 'commission_rate' => '0.1500', 'effective_from' => '2026-01-01']);
    schemaExpectUniqueViolation('marketplace_fees', ['marketplace_account_id' => $accountId, 'commission_rate' => '0.1600', 'effective_from' => '2026-01-01']);
});

test('deleting a product cascades its costs and kit components', function () {
    $kitId = schemaCreateProduct('KIT');
    $componentId = schemaCreateProduct('COMP');
    schemaInsertRow('product_costs', ['product_id' => $kitId, 'cost' => '10.00', 'effective_from' => '2026-01-01']);
    schemaInsertRow('product_components', ['kit_product_id' => $kitId, 'component_product_id' => $componentId, 'quantity' => 1]);

    DB::table('products')->where('id', $kitId)->delete();

    expect(DB::table('product_costs')->count())->toBe(0)
        ->and(DB::table('product_components')->count())->toBe(0);
});

function schemaCreateImport(int $accountId): int
{
    $typeId = DB::table('import_types')->where('slug', 'pedidos')->value('id')
        ?? schemaInsertRow('import_types', ['name' => 'Pedidos', 'slug' => 'pedidos']);
    $statusId = DB::table('import_statuses')->where('slug', 'pendente')->value('id')
        ?? schemaInsertRow('import_statuses', ['name' => 'Pendente', 'slug' => 'pendente']);

    return schemaInsertRow('imports', [
        'user_id' => User::factory()->create()->id,
        'marketplace_account_id' => $accountId,
        'import_type_id' => $typeId,
        'import_status_id' => $statusId,
        'file_path' => 'imports/arquivo.xlsx',
        'original_filename' => 'arquivo.xlsx',
    ]);
}

test('imports have counters defaulting to zero and errors store row_data as jsonb', function () {
    $importId = schemaCreateImport(schemaCreateMarketplaceAccount());

    expect(DB::table('imports')->find($importId))
        ->total_rows->toBe(0)
        ->ok_rows->toBe(0)
        ->error_rows->toBe(0);

    schemaInsertRow('import_errors', ['import_id' => $importId, 'row_number' => 3, 'message' => 'SKU vazio', 'row_data' => json_encode(['sku' => null])]);

    expect(DB::selectOne("select data_type from information_schema.columns where table_name = 'import_errors' and column_name = 'row_data'")->data_type)->toBe('jsonb')
        ->and(Schema::hasIndex('imports', ['marketplace_account_id', 'created_at']))->toBeTrue()
        ->and(Schema::hasIndex('import_errors', ['import_id']))->toBeTrue();

    DB::table('imports')->where('id', $importId)->delete();

    expect(DB::table('import_errors')->count())->toBe(0);
});

function schemaCreateOrder(int $accountId, string $orderCode = 'PED-1'): int
{
    $statusId = DB::table('order_statuses')->where('slug', 'pago')->value('id')
        ?? schemaInsertRow('order_statuses', ['name' => 'Pago', 'slug' => 'pago']);

    return schemaInsertRow('orders', [
        'marketplace_account_id' => $accountId,
        'order_code' => $orderCode,
        'sold_at' => '2026-11-10',
        'order_status_id' => $statusId,
        'gross_amount' => '100.00',
        'expected_net_amount' => '80.00',
        'import_id' => schemaCreateImport($accountId),
    ]);
}

function schemaCreateOrderItem(int $orderId): int
{
    return schemaInsertRow('order_items', [
        'order_id' => $orderId,
        'external_listing_code' => 'MLB123',
        'quantity' => 1,
        'unit_price' => '100.00',
        'gross_amount' => '100.00',
        'net_amount' => '80.00',
    ]);
}

test('duplicate order_code in the same account fails', function () {
    $accountId = schemaCreateMarketplaceAccount();
    schemaCreateOrder($accountId, 'PED-1');

    expect(fn () => DB::transaction(fn () => schemaCreateOrder($accountId, 'PED-1')))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('same order_code in different accounts is accepted', function () {
    schemaCreateOrder(schemaCreateMarketplaceAccount('Loja A'), 'PED-1');
    schemaCreateOrder(schemaCreateMarketplaceAccount('Loja B'), 'PED-1');

    expect(DB::table('orders')->where('order_code', 'PED-1')->count())->toBe(2);
});

test('orders keep Etapa 2 fields and unlinked item fields nullable', function () {
    $orderId = schemaCreateOrder(schemaCreateMarketplaceAccount());
    $itemId = schemaCreateOrderItem($orderId);

    expect(DB::table('orders')->find($orderId))
        ->received_net_amount->toBeNull()
        ->payout_date->toBeNull()
        ->expected_payout_date->toBeNull()
        ->reconciliation_status_id->toBeNull();

    expect(DB::table('order_items')->find($itemId))
        ->product_id->toBeNull()
        ->listing_id->toBeNull()
        ->unit_cost->toBeNull()
        ->packaging_cost->toBeNull()
        ->tax_amount->toBeNull()
        ->contribution_margin->toBeNull()
        ->external_variation->toBe('');

    expect(Schema::hasIndex('orders', ['marketplace_account_id', 'sold_at']))->toBeTrue()
        ->and(Schema::hasIndex('orders', ['sold_at']))->toBeTrue();
});

test('order_items has a partial index for unlinked items', function () {
    $indexDefinition = DB::table('pg_indexes')
        ->where('tablename', 'order_items')
        ->where('indexname', 'order_items_unlinked_listing_index')
        ->value('indexdef');

    expect($indexDefinition)
        ->toContain('(external_listing_code, external_variation)')
        ->toContain('WHERE (product_id IS NULL)');
});

test('deleting an order removes its order_items', function () {
    $orderId = schemaCreateOrder(schemaCreateMarketplaceAccount());
    schemaCreateOrderItem($orderId);
    schemaCreateOrderItem($orderId);

    DB::table('orders')->where('id', $orderId)->delete();

    expect(DB::table('order_items')->count())->toBe(0);
});

test('deleting a marketplace account with orders fails', function () {
    $accountId = schemaCreateMarketplaceAccount();
    schemaCreateOrder($accountId);

    expect(fn () => DB::transaction(fn () => DB::table('marketplace_accounts')->where('id', $accountId)->delete()))
        ->toThrow(QueryException::class, 'Restrict violation');

    expect(DB::table('marketplace_accounts')->where('id', $accountId)->exists())->toBeTrue();
});

test('fixed_expenses can be copied once per month from the same source', function () {
    $categoryId = schemaInsertRow('expense_categories', ['name' => 'Aluguel', 'slug' => 'aluguel']);
    $expense = ['expense_category_id' => $categoryId, 'description' => 'Aluguel', 'amount' => '1500.00'];

    $sourceId = schemaInsertRow('fixed_expenses', [...$expense, 'competence_month' => '2026-10-01', 'is_recurring' => true]);
    schemaInsertRow('fixed_expenses', [...$expense, 'competence_month' => '2026-11-01']);
    schemaInsertRow('fixed_expenses', [...$expense, 'competence_month' => '2026-11-01']);
    schemaInsertRow('fixed_expenses', [...$expense, 'competence_month' => '2026-11-01', 'copied_from_id' => $sourceId]);

    schemaExpectUniqueViolation('fixed_expenses', [...$expense, 'competence_month' => '2026-11-01', 'copied_from_id' => $sourceId]);
    expect(DB::table('fixed_expenses')->where('competence_month', '2026-11-01')->count())->toBe(3)
        ->and(DB::table('fixed_expenses')->whereNull('copied_from_id')->value('is_recurring'))->toBeTrue();
});

test('pricing_parameters are unique per competence month with defaults', function () {
    $parameters = ['competence_month' => '2026-11-01', 'fixed_expense_rate' => '0.1000', 'tax_rate' => '0.0600', 'target_margin_rate' => '0.1500'];

    $id = schemaInsertRow('pricing_parameters', $parameters);

    expect(DB::table('pricing_parameters')->find($id))
        ->calculated_fixed_expense_rate->toBeNull()
        ->is_fixed_expense_rate_manual->toBeFalse()
        ->other_variable_expense_rate->toBe('0.0000')
        ->tax_rate->toBe('0.0600');

    schemaExpectUniqueViolation('pricing_parameters', $parameters);
});
