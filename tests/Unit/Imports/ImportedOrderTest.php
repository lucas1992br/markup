<?php

use App\Imports\Data\ImportedOrder;
use App\Imports\Data\ImportedOrderItem;
use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\InvalidImportedDataException;
use Carbon\CarbonImmutable;

/**
 * @param  list<ImportedOrderItem>|null  $items
 */
function importedOrderWithStatus(string $statusSlug, ?array $items = null): ImportedOrder
{
    return new ImportedOrder(
        orderCode: 'PED-1',
        soldAt: CarbonImmutable::parse('2026-03-15'),
        statusSlug: $statusSlug,
        items: $items ?? [new ImportedOrderItem('LST-1', 1, '10.00')],
        fees: '3.00',
        sellerShipping: '2.00',
    );
}

test('order rejects a status outside the order statuses slugs', function () {
    importedOrderWithStatus('extraviado');
})->throws(InvalidImportedDataException::class, 'Status de pedido desconhecido: "extraviado".');

test('order accepts every order status slug', function (string $slug) {
    expect(importedOrderWithStatus($slug)->statusSlug)->toBe($slug);
})->with(['pago', 'enviado', 'entregue', 'cancelado', 'devolvido']);

test('order gross amount is the sum of its items', function () {
    $order = importedOrderWithStatus('pago', [
        new ImportedOrderItem('LST-1', 2, '33.33'),
        new ImportedOrderItem('LST-2', 1, '10.5', sku: 'SKU-2', variation: 'Azul'),
        new ImportedOrderItem('LST-3', 3, '9.99', grossAmount: '29.97'),
    ]);

    expect($order)
        ->grossAmount->toBe('107.13')
        ->expectedNetAmount->toBe('102.13')
        ->and($order->items)->toHaveCount(3)
        ->and($order->items[1])
        ->unitPrice->toBe('10.50')
        ->grossAmount->toBe('10.50')
        ->sku->toBe('SKU-2')
        ->variation->toBe('Azul');
});

test('order rejects invalid amounts and empty items', function (array $overrides, string $message) {
    expect(fn () => new ImportedOrder(...[
        'orderCode' => 'PED-1',
        'soldAt' => CarbonImmutable::parse('2026-03-15'),
        'statusSlug' => 'pago',
        'items' => [new ImportedOrderItem('LST-1', 1, '10.00')],
        ...$overrides,
    ]))->toThrow(InvalidImportedDataException::class, $message);
})->with([
    'no items' => [['items' => []], 'Pedido sem itens.'],
    'text fee' => [['fees' => 'abc'], 'Valor inválido em tarifas'],
    'empty code' => [['orderCode' => ' '], 'Campo obrigatório vazio'],
]);

test('item rejects a non positive quantity', function () {
    new ImportedOrderItem('LST-1', 0, '10.00');
})->throws(InvalidImportedDataException::class, 'Quantidade inválida: 0.');

test('parsed row carries the line number and either the order or the error', function () {
    $order = importedOrderWithStatus('pago');

    $parsed = ParsedRow::order(2, $order, ['order_code' => 'PED-1'], lineCount: 3);
    $rejected = ParsedRow::error(7, 'Status de pedido desconhecido.', ['status' => 'x']);

    expect($parsed->failed())->toBeFalse()
        ->and($parsed)->rowNumber->toBe(2)->order->toBe($order)->error->toBeNull()->lineCount->toBe(3)
        ->and($rejected->failed())->toBeTrue()
        ->and($rejected)->rowNumber->toBe(7)->order->toBeNull()->error->toBe('Status de pedido desconhecido.')
        ->rowData->toBe(['status' => 'x']);
});
