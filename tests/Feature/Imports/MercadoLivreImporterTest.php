<?php

use App\Imports\Data\ParsedRow;
use App\Imports\ImporterRegistry;
use App\Imports\MercadoLivre\MercadoLivreOrderImporter;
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

    app()->instance(ImporterRegistry::class, new ImporterRegistry([new MercadoLivreOrderImporter]));
});

/**
 * Absolute path of the real (anonymized) Mercado Livre sales report.
 */
function mercadoLivreFixturePath(): string
{
    return base_path('tests/fixtures/imports/mercado_livre/mercado-livre-vendas.xlsx');
}

/**
 * A line of the Mercado Livre report: approved and delivered payment of 100,00 with 88,00 received.
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function mercadoLivreLine(array $overrides = []): array
{
    return [
        MercadoLivreOrderImporter::ORDER_CODE => '2000000000000001',
        MercadoLivreOrderImporter::SOLD_AT => '15/03/2026 10:20:30',
        MercadoLivreOrderImporter::PAYOUT_DATE => '30/03/2026 08:00:00',
        MercadoLivreOrderImporter::PAYMENT_STATUS => 'approved',
        MercadoLivreOrderImporter::SHIPMENT_STATUS => 'delivered',
        MercadoLivreOrderImporter::LISTING_CODE => 'MLB100',
        MercadoLivreOrderImporter::SKU => 'SKU-1',
        MercadoLivreOrderImporter::AMOUNT => '100.00',
        MercadoLivreOrderImporter::MERCADO_PAGO_FEE => '0.00',
        MercadoLivreOrderImporter::MARKETPLACE_FEE => '0.00',
        MercadoLivreOrderImporter::SHIPPING => '0.00',
        MercadoLivreOrderImporter::DISCOUNT => '0.00',
        MercadoLivreOrderImporter::NET_AMOUNT => '88.00',
        ...$overrides,
    ];
}

/**
 * Write lines in the Mercado Livre report layout.
 *
 * @param  list<array<string, string>>  $lines
 * @param  list<string>  $header
 */
function mercadoLivreSpreadsheet(array $lines, array $header = MercadoLivreOrderImporter::REQUIRED_COLUMNS): string
{
    return FixtureSpreadsheet::write($lines, $header);
}

/**
 * @return list<ParsedRow>
 */
function parseMercadoLivre(string $path): array
{
    return iterator_to_array((new MercadoLivreOrderImporter)->parse($path), false);
}

/**
 * Run the import job of a Mercado Livre account over the given spreadsheet.
 */
function importMercadoLivre(string $path): Import
{
    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();
    $import = Import::factory()->create(['marketplace_account_id' => $account->id]);

    $import->update(['file_path' => "imports/{$import->id}.xlsx"]);
    Storage::disk('local')->put($import->file_path, file_get_contents($path));

    ProcessOrderImport::dispatchSync($import);

    return $import->fresh(['importStatus']);
}

test('registry resolves the Mercado Livre importer outside the test suite', function () {
    app()->forgetInstance(ImporterRegistry::class);
    app()->detectEnvironment(fn (): string => 'local');

    $account = MarketplaceAccount::factory()->forMarketplace(Marketplace::MERCADO_LIVRE)->create();

    expect(app(ImporterRegistry::class)->forAccount($account))->toBeInstanceOf(MercadoLivreOrderImporter::class);
});

test('real report imports every sale with gross and net totals matching the spreadsheet', function () {
    $reader = new Reader;
    $reader->open(mercadoLivreFixturePath());
    $header = null;
    $linesBySale = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $cells = $row->toArray();

            if ($header === null) {
                $header = $cells;

                continue;
            }

            $line = array_combine($header, $cells);
            $linesBySale[$line[MercadoLivreOrderImporter::ORDER_CODE]][] = $line;
        }
    }

    $reader->close();

    $spreadsheetGross = '0';
    $spreadsheetNet = '0';

    foreach ($linesBySale as $lines) {
        $paidLines = array_filter($lines, fn (array $line): bool => ! in_array($line[MercadoLivreOrderImporter::PAYMENT_STATUS], ['rejected', 'cancelled'], true));

        foreach ($paidLines ?: [$lines[0]] as $line) {
            $spreadsheetGross = Decimal::money(Decimal::add($spreadsheetGross, $line[MercadoLivreOrderImporter::AMOUNT]));
        }

        foreach ($lines as $line) {
            $spreadsheetNet = Decimal::money(Decimal::add($spreadsheetNet, $line[MercadoLivreOrderImporter::NET_AMOUNT]));
        }
    }

    $import = importMercadoLivre(mercadoLivreFixturePath());

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED)
        ->total_rows->toBe(602)
        ->ok_rows->toBe(602)
        ->error_rows->toBe(0)
        ->and(Order::count())->toBe(586)->toBe(count($linesBySale))
        ->and($spreadsheetGross)->toBe('25412.43')
        ->and($spreadsheetNet)->toBe('17564.89')
        ->and(Decimal::money((string) Order::sum('gross_amount')))->toBe($spreadsheetGross)
        ->and(Decimal::money((string) Order::sum('expected_net_amount')))->toBe($spreadsheetNet);
});

test('real report maps a delivered sale with its listing, fees and payout date', function () {
    importMercadoLivre(mercadoLivreFixturePath());

    $order = Order::with(['orderStatus', 'items'])->where('order_code', '2000014076178020')->sole();

    expect($order)
        ->orderStatus->slug->toBe('entregue')
        ->sold_at->toDateString()->toBe('2025-11-30')
        ->expected_payout_date->toDateString()->toBe('2025-12-16')
        ->gross_amount->toBe('31.61')
        ->fees->toBe('10.14')
        ->expected_net_amount->toBe('21.47')
        ->and($order->items->sole())
        ->external_listing_code->toBe('MLB5579986744')
        ->external_sku->toBe('DESCANSO DE PANELA 14,5 CM - 8 und.')
        ->quantity->toBe(1)
        ->unit_price->toBe('31.61');
});

test('sale with two items on separate lines becomes one order with both items', function () {
    $path = mercadoLivreSpreadsheet([
        mercadoLivreLine([MercadoLivreOrderImporter::LISTING_CODE => 'MLB100', MercadoLivreOrderImporter::AMOUNT => '100.00', MercadoLivreOrderImporter::NET_AMOUNT => '88.00']),
        mercadoLivreLine([MercadoLivreOrderImporter::ORDER_CODE => '2000000000000002']),
        mercadoLivreLine([MercadoLivreOrderImporter::LISTING_CODE => 'MLB200', MercadoLivreOrderImporter::SKU => 'SKU-2', MercadoLivreOrderImporter::AMOUNT => '50.00', MercadoLivreOrderImporter::NET_AMOUNT => '42.00', MercadoLivreOrderImporter::SHIPPING => '-5.00']),
    ]);

    $import = importMercadoLivre($path);
    $order = Order::with('items')->where('order_code', '2000000000000001')->sole();

    expect($import)->total_rows->toBe(3)->ok_rows->toBe(3)
        ->and(Order::count())->toBe(2)
        ->and($order)
        ->gross_amount->toBe('150.00')
        ->seller_shipping->toBe('5.00')
        ->expected_net_amount->toBe('130.00')
        ->fees->toBe('15.00')
        ->and($order->items->pluck('external_listing_code')->sort()->values()->all())->toBe(['MLB100', 'MLB200']);
});

test('failed payment attempts are ignored when the sale has a paid line', function () {
    $rows = parseMercadoLivre(mercadoLivreSpreadsheet([
        mercadoLivreLine([MercadoLivreOrderImporter::PAYMENT_STATUS => 'rejected', MercadoLivreOrderImporter::NET_AMOUNT => '0.00']),
        mercadoLivreLine(),
    ]));

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->lineCount->toBe(2)
        ->and($rows[0]->order)->grossAmount->toBe('100.00')->statusSlug->toBe('entregue')
        ->and($rows[0]->order->items)->toHaveCount(1);
});

test('payment and shipment statuses map to the order status slugs', function (string $paymentStatus, string $shipmentStatus, string $expectedSlug) {
    $rows = parseMercadoLivre(mercadoLivreSpreadsheet([
        mercadoLivreLine([
            MercadoLivreOrderImporter::PAYMENT_STATUS => $paymentStatus,
            MercadoLivreOrderImporter::SHIPMENT_STATUS => $shipmentStatus,
        ]),
    ]));

    expect($rows[0]->order->statusSlug)->toBe($expectedSlug);
})->with([
    'approved without shipment' => ['approved', '', 'pago'],
    'approved shipped' => ['approved', 'shipped', 'enviado'],
    'approved delivered' => ['approved', 'delivered', 'entregue'],
    'approved shipment cancelled' => ['approved', 'cancelled', 'cancelado'],
    'refunded before shipping' => ['refunded', 'cancelled', 'cancelado'],
    'refunded after delivery' => ['refunded', 'delivered', 'devolvido'],
    'charged back after delivery' => ['charged_back', 'delivered', 'devolvido'],
    'only failed attempts' => ['cancelled', '', 'cancelado'],
]);

test('sale with only failed attempts is cancelled without fees nor net amount', function () {
    $rows = parseMercadoLivre(mercadoLivreSpreadsheet([
        mercadoLivreLine([MercadoLivreOrderImporter::PAYMENT_STATUS => 'rejected', MercadoLivreOrderImporter::NET_AMOUNT => '0.00']),
    ]));

    expect($rows[0]->order)
        ->statusSlug->toBe('cancelado')
        ->grossAmount->toBe('100.00')
        ->fees->toBe('0.00')
        ->expectedNetAmount->toBe('0.00')
        ->expectedPayoutDate->toBeNull();
});

test('brazilian number and date formats are converted', function () {
    $rows = parseMercadoLivre(mercadoLivreSpreadsheet([
        mercadoLivreLine([
            MercadoLivreOrderImporter::SOLD_AT => '05/01/2026',
            MercadoLivreOrderImporter::AMOUNT => 'R$ 1.234,56',
            MercadoLivreOrderImporter::SHIPPING => '-1.000',
            MercadoLivreOrderImporter::DISCOUNT => '-10,5',
            MercadoLivreOrderImporter::NET_AMOUNT => '100,06',
        ]),
    ]));

    expect($rows[0]->order)
        ->soldAt->toDateString()->toBe('2026-01-05')
        ->grossAmount->toBe('1234.56')
        ->sellerShipping->toBe('1000.00')
        ->otherDiscounts->toBe('10.50')
        ->expectedNetAmount->toBe('100.06')
        ->fees->toBe('124.00');
});

test('changed header fails the import listing the missing columns', function () {
    $header = MercadoLivreOrderImporter::REQUIRED_COLUMNS;
    $header[array_search(MercadoLivreOrderImporter::NET_AMOUNT, $header, true)] = 'Valor recebido';

    $import = importMercadoLivre(mercadoLivreSpreadsheet([mercadoLivreLine()], $header));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::FAILED)
        ->failure_message->toBe('Cabeçalho da planilha inválido: colunas ausentes: Valor total recebido (net_received_amount).')
        ->and(Order::count())->toBe(0);
});

test('unknown status is logged in import errors without aborting the import', function () {
    $path = mercadoLivreSpreadsheet([
        mercadoLivreLine(),
        mercadoLivreLine([MercadoLivreOrderImporter::ORDER_CODE => '2000000000000002', MercadoLivreOrderImporter::PAYMENT_STATUS => 'pending']),
        mercadoLivreLine([MercadoLivreOrderImporter::ORDER_CODE => '2000000000000003', MercadoLivreOrderImporter::SOLD_AT => '31/02/2026']),
    ]);

    $import = importMercadoLivre($path);
    $errors = $import->errors()->orderBy('row_number')->get();

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED_WITH_ERRORS)
        ->ok_rows->toBe(1)
        ->error_rows->toBe(2)
        ->and($errors)->toHaveCount(2)
        ->and($errors[0])->row_number->toBe(3)->message->toBe('Status de pedido desconhecido: "pending".')
        ->and($errors[0]->row_data)->toMatchArray([MercadoLivreOrderImporter::ORDER_CODE => '2000000000000002'])
        ->and($errors[1])->row_number->toBe(4)->message->toBe('Data inválida em data da compra: "31/02/2026".')
        ->and(Order::pluck('order_code')->all())->toBe(['2000000000000001'])
        ->and(OrderItem::count())->toBe(1);
});
