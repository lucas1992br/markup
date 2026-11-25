<?php

use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\ImporterNotAvailableException;
use App\Imports\Exceptions\InvalidImportLayoutException;
use App\Imports\Fixture\FixtureImporter;
use App\Imports\ImporterRegistry;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use Tests\Fixtures\Imports\FixtureSpreadsheet;

test('registry returns the fixture importer while running tests', function (string $marketplaceSlug) {
    $account = MarketplaceAccount::factory()->forMarketplace($marketplaceSlug)->create();

    expect(app(ImporterRegistry::class)->forAccount($account))->toBeInstanceOf(FixtureImporter::class);
})->with([Marketplace::MERCADO_LIVRE, Marketplace::SHOPEE, Marketplace::TIKTOK_SHOP]);

test('marketplace without importer throws a handled exception', function () {
    $marketplace = Marketplace::create(['name' => 'Magalu', 'slug' => 'magalu', 'is_active' => true]);
    $account = MarketplaceAccount::factory()->create(['marketplace_id' => $marketplace->id]);

    app(ImporterRegistry::class)->forAccount($account);
})->throws(ImporterNotAvailableException::class, 'Importador ainda não disponível para Magalu.');

test('fixture importer rejects a header in another layout', function () {
    $importer = new FixtureImporter;

    $importer->validateHeader($importer->readHeader(FixtureSpreadsheet::path('cabecalho-invalido.xlsx')));
})->throws(InvalidImportLayoutException::class, 'Cabeçalho da planilha inválido: colunas ausentes: order_code');

test('fixture importer groups the lines of the same order into one order with its items', function () {
    $importer = new FixtureImporter;
    $path = FixtureSpreadsheet::path('pedidos-validos.xlsx');

    $importer->validateHeader($importer->readHeader($path));
    $rows = iterator_to_array($importer->parse($path), false);

    expect($rows)->toHaveCount(3)
        ->and(collect($rows)->every(fn (ParsedRow $row): bool => ! $row->failed()))->toBeTrue()
        ->and($rows[0])->rowNumber->toBe(2)->lineCount->toBe(2)
        ->and($rows[0]->order)
        ->orderCode->toBe('PED-100')
        ->grossAmount->toBe('100.00')
        ->fees->toBe('12.00')
        ->and($rows[0]->order->items)->toHaveCount(2)
        ->and($rows[0]->order->items[1])->listingCode->toBe('LST-B')->variation->toBe('Azul')->quantity->toBe(2)
        ->and($rows[2])->rowNumber->toBe(5)
        ->and($rows[2]->order)->statusSlug->toBe('entregue')->soldAt->toDateString()->toBe('2026-03-25');
});

test('fixture importer reports invalid lines with their number and data without stopping', function () {
    $importer = new FixtureImporter;

    $rows = collect(iterator_to_array($importer->parse(FixtureSpreadsheet::path('pedidos-com-erros.xlsx')), false));
    $errors = $rows->filter(fn (ParsedRow $row): bool => $row->failed())->values();

    expect($rows)->toHaveCount(4)
        ->and($errors)->toHaveCount(2)
        ->and($errors[0])->rowNumber->toBe(3)->error->toBe('Status de pedido desconhecido: "extraviado".')
        ->and($errors[0]->rowData['order_code'])->toBe('PED-201')
        ->and($errors[1])->rowNumber->toBe(4)->error->toBe('Quantidade inválida: "dois".');
});

test('fixture importer rejects every line of an order when one of its lines is invalid', function () {
    $path = FixtureSpreadsheet::write([
        FixtureSpreadsheet::line(['order_code' => 'PED-1', 'listing_code' => 'LST-1']),
        FixtureSpreadsheet::line(['order_code' => 'PED-1', 'listing_code' => 'LST-2', 'unit_price' => 'abc']),
    ]);

    $rows = iterator_to_array((new FixtureImporter)->parse($path), false);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->failed()->toBeTrue()->error->toBe('Pedido PED-1 ignorado: a linha 3 do pedido é inválida.')
        ->and($rows[1])->failed()->toBeTrue()->error->toBe('Valor inválido em preço unitário: "abc".');
});
