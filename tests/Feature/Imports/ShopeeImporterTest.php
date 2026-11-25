<?php

use App\Imports\Data\ParsedRow;
use App\Imports\ImporterRegistry;
use App\Imports\Shopee\ShopeeOrderImporter;
use App\Jobs\ProcessOrderImport;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Decimal;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Fixtures\Imports\FixtureSpreadsheet;

beforeEach(function () {
    Storage::fake('local');

    app()->instance(ImporterRegistry::class, new ImporterRegistry([new ShopeeOrderImporter]));
});

/**
 * Absolute path of the real (anonymized) Shopee transaction report.
 */
function shopeeFixturePath(): string
{
    return base_path('tests/fixtures/imports/shopee/shopee-vendas.xlsx');
}

/**
 * A line of the Shopee transaction report: completed income of 35,36 for an order of 2026-10-08.
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function shopeeLine(array $overrides = []): array
{
    return [
        ShopeeOrderImporter::DATE => '2026-10-20 14:24:03',
        ShopeeOrderImporter::TRANSACTION_TYPE => 'Renda do pedido',
        ShopeeOrderImporter::DESCRIPTION => 'Renda do pedido  #2610083B36SYU7',
        ShopeeOrderImporter::ORDER_CODE => '2610083B36SYU7',
        ShopeeOrderImporter::DIRECTION => 'Entrada',
        ShopeeOrderImporter::AMOUNT => '35.36',
        ShopeeOrderImporter::STATUS => 'Transação completa',
        ...$overrides,
    ];
}

/**
 * A refund debit of the Shopee transaction report for the given order.
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function shopeeRefundLine(string $orderCode, string $amount, array $overrides = []): array
{
    return shopeeLine([
        ShopeeOrderImporter::TRANSACTION_TYPE => 'Ajuste',
        ShopeeOrderImporter::DESCRIPTION => "Débito referente ao pedido {$orderCode} devido à solicitação de reembolso / devolução e reembolso aprovado",
        ShopeeOrderImporter::ORDER_CODE => $orderCode,
        ShopeeOrderImporter::DIRECTION => 'Saída',
        ShopeeOrderImporter::AMOUNT => $amount,
        ...$overrides,
    ]);
}

/**
 * Write lines in the Shopee transaction table layout (header on the first line).
 *
 * @param  list<array<string, string>>  $lines
 * @param  list<string>  $header
 */
function shopeeSpreadsheet(array $lines, array $header = ShopeeOrderImporter::REQUIRED_COLUMNS): string
{
    return FixtureSpreadsheet::write($lines, $header);
}

/**
 * @return list<ParsedRow>
 */
function parseShopee(string $path): array
{
    return iterator_to_array((new ShopeeOrderImporter)->parse($path), false);
}

/**
 * Run the import job of a Shopee account over the given spreadsheet.
 */
function importShopee(string $path): Import
{
    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();
    $import = Import::factory()->create(['marketplace_account_id' => $account->id]);

    $import->update(['file_path' => "imports/{$import->id}.xlsx"]);
    Storage::disk('local')->put($import->file_path, file_get_contents($path));

    ProcessOrderImport::dispatchSync($import);

    return $import->fresh(['importStatus']);
}

test('registry resolves the Shopee importer outside the test suite', function () {
    app()->forgetInstance(ImporterRegistry::class);
    app()->detectEnvironment(fn (): string => 'local');

    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::SHOPEE)->create();

    expect(app(ImporterRegistry::class)->forAccount($account))->toBeInstanceOf(ShopeeOrderImporter::class);
});

test('real report imports every order with gross and net totals matching the spreadsheet', function () {
    $reader = new Reader;
    $reader->open(shopeeFixturePath());
    $header = null;
    $incomingTotal = null;
    $linesByOrder = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $cells = $row->toArray();

            if ($header === null) {
                if ($cells[0] === 'Entrada total de dinheiro') {
                    $incomingTotal = Decimal::money((string) $cells[4]);
                }

                $header = $cells[0] === ShopeeOrderImporter::DATE ? $cells : null;

                continue;
            }

            $line = array_combine($header, $cells);

            if ($line[ShopeeOrderImporter::TRANSACTION_TYPE] !== 'Saques') {
                $linesByOrder[$line[ShopeeOrderImporter::ORDER_CODE]][] = $line;
            }
        }
    }

    $reader->close();

    $spreadsheetNet = '0';

    foreach ($linesByOrder as $lines) {
        foreach ($lines as $line) {
            $spreadsheetNet = Decimal::money(Decimal::add($spreadsheetNet, (string) $line[ShopeeOrderImporter::AMOUNT]));
        }
    }

    $import = importShopee(shopeeFixturePath());

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED)
        ->total_rows->toBe(315)
        ->ok_rows->toBe(315)
        ->error_rows->toBe(0)
        ->and(Order::count())->toBe(314)->toBe(count($linesByOrder))
        ->and($incomingTotal)->toBe('4401.89')
        ->and($spreadsheetNet)->toBe('4324.42')
        ->and(Decimal::money((string) Order::sum('gross_amount')))->toBe($incomingTotal)
        ->and(Decimal::money((string) Order::sum('expected_net_amount')))->toBe($spreadsheetNet);
});

test('real report maps an order income with the sale date from the order ID', function () {
    importShopee(shopeeFixturePath());

    $order = Order::with(['orderStatus', 'items'])->where('order_code', '2610083B36SYU7')->sole();

    expect($order)
        ->orderStatus->slug->toBe('entregue')
        ->sold_at->toDateString()->toBe('2026-10-08')
        ->expected_payout_date->toDateString()->toBe('2026-10-20')
        ->gross_amount->toBe('35.36')
        ->fees->toBe('0.00')
        ->expected_net_amount->toBe('35.36')
        ->and($order->items->sole())
        ->external_listing_code->toBe('2610083B36SYU7')
        ->external_sku->toBeNull()
        ->quantity->toBe(1)
        ->unit_price->toBe('35.36');
});

test('income and refund debit of the same order become one returned order', function () {
    $path = shopeeSpreadsheet([
        shopeeLine([ShopeeOrderImporter::DATE => '2026-10-16 15:41:29']),
        shopeeLine([ShopeeOrderImporter::ORDER_CODE => '261009639HNB7K', ShopeeOrderImporter::AMOUNT => '22.69']),
        shopeeRefundLine('2610083B36SYU7', '-40.00', [ShopeeOrderImporter::DATE => '2026-10-18 10:00:00']),
        shopeeLine([ShopeeOrderImporter::DATE => '2026-10-20 08:00:00', ShopeeOrderImporter::TRANSACTION_TYPE => 'Saques', ShopeeOrderImporter::ORDER_CODE => '-', ShopeeOrderImporter::DIRECTION => 'Saída', ShopeeOrderImporter::AMOUNT => '-58.05']),
    ]);

    $import = importShopee($path);
    $order = Order::with(['orderStatus', 'items'])->where('order_code', '2610083B36SYU7')->sole();

    expect($import)->importStatus->slug->toBe(ImportStatus::COMPLETED)->total_rows->toBe(3)->ok_rows->toBe(3)
        ->and(Order::count())->toBe(2)
        ->and($order)
        ->orderStatus->slug->toBe('devolvido')
        ->gross_amount->toBe('35.36')
        ->other_discounts->toBe('40.00')
        ->expected_net_amount->toBe('-4.64')
        ->expected_payout_date->toDateString()->toBe('2026-10-18')
        ->and($order->items)->toHaveCount(1);
});

test('adjustment without refund keeps the order delivered and falls back to the movement date', function () {
    $rows = parseShopee(shopeeSpreadsheet([
        shopeeLine([
            ShopeeOrderImporter::DATE => '05/10/2026 22:36:40',
            ShopeeOrderImporter::TRANSACTION_TYPE => 'Ajuste',
            ShopeeOrderImporter::DESCRIPTION => 'Débito por diferencial de alíquota do ICMS (DIFAL)',
            ShopeeOrderImporter::ORDER_CODE => 'ABC123XYZ',
            ShopeeOrderImporter::DIRECTION => 'Saída',
            ShopeeOrderImporter::AMOUNT => '-1.234,50',
        ]),
    ]));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->order)
        ->statusSlug->toBe('entregue')
        ->soldAt->toDateString()->toBe('2026-10-05')
        ->grossAmount->toBe('0.00')
        ->otherDiscounts->toBe('1234.50')
        ->expectedNetAmount->toBe('-1234.50');
});

test('changed header fails the import listing the missing columns', function () {
    $header = ShopeeOrderImporter::REQUIRED_COLUMNS;
    $header[array_search(ShopeeOrderImporter::AMOUNT, $header, true)] = 'Quantia';

    $import = importShopee(shopeeSpreadsheet([shopeeLine()], $header));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::FAILED)
        ->failure_message->toBe('Cabeçalho da planilha inválido: colunas ausentes: Valor.')
        ->and(Order::count())->toBe(0);
});

test('unknown status is logged in import errors without aborting the import', function () {
    $path = shopeeSpreadsheet([
        shopeeLine(),
        shopeeLine([ShopeeOrderImporter::ORDER_CODE => '261009639HNB7K', ShopeeOrderImporter::STATUS => 'Em processamento']),
        shopeeLine([ShopeeOrderImporter::ORDER_CODE => '261016RB4EC5XR', ShopeeOrderImporter::TRANSACTION_TYPE => 'Recarga']),
        shopeeLine([ShopeeOrderImporter::ORDER_CODE => '261016RB4EC5XR', ShopeeOrderImporter::AMOUNT => '3.82']),
    ]);

    $import = importShopee($path);
    $errors = $import->errors()->orderBy('row_number')->get();

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED_WITH_ERRORS)
        ->ok_rows->toBe(1)
        ->error_rows->toBe(3)
        ->and($errors)->toHaveCount(3)
        ->and($errors[0])->row_number->toBe(3)->message->toBe('Status de pedido desconhecido: "Em processamento".')
        ->and($errors[0]->row_data)->toMatchArray([ShopeeOrderImporter::ORDER_CODE => '261009639HNB7K'])
        ->and($errors[1])->row_number->toBe(4)->message->toBe('Tipo de transação desconhecido: "Recarga".')
        ->and($errors[2])->row_number->toBe(5)->message->toBe('Pedido 261016RB4EC5XR ignorado: a linha 4 do pedido é inválida.')
        ->and(Order::pluck('order_code')->all())->toBe(['2610083B36SYU7'])
        ->and(OrderItem::count())->toBe(1);
});
