<?php

use App\Imports\Data\ImportedOrder;
use App\Jobs\ProcessOrderImport;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Imports\OrderUpsertService;
use App\Services\Profitability\OrderAllocator;
use App\Services\Profitability\OrderItemCostingService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Imports\FixtureSpreadsheet;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Pending import whose stored spreadsheet is a copy of the given sample file.
 */
function pendingImportOf(string $fixtureFile, ?MarketplaceAccount $account = null): Import
{
    $import = Import::factory()->create([
        'marketplace_account_id' => ($account ?? MarketplaceAccount::factory()->create())->id,
    ]);

    $import->update(['file_path' => "imports/{$import->id}.xlsx"]);
    Storage::disk('local')->put($import->file_path, file_get_contents(FixtureSpreadsheet::path($fixtureFile)));

    return $import;
}

function runImportJob(Import $import): Import
{
    ProcessOrderImport::dispatchSync($import);

    return $import->fresh(['importStatus']);
}

test('valid file finishes as completed with the right counters', function () {
    $import = runImportJob(pendingImportOf('pedidos-validos.xlsx'));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED)
        ->total_rows->toBe(4)
        ->ok_rows->toBe(4)
        ->error_rows->toBe(0)
        ->failure_message->toBeNull()
        ->started_at->not->toBeNull()
        ->finished_at->not->toBeNull()
        ->and(Order::where('import_id', $import->id)->pluck('order_code')->sort()->values()->all())
        ->toBe(['PED-100', 'PED-101', 'PED-102'])
        ->and(OrderItem::count())->toBe(4)
        ->and($import->errors()->count())->toBe(0);
});

test('two invalid rows finish as completed with errors logging them and keeping the other orders', function () {
    $import = runImportJob(pendingImportOf('pedidos-com-erros.xlsx'));

    $errors = $import->errors()->orderBy('row_number')->get();

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::COMPLETED_WITH_ERRORS)
        ->total_rows->toBe(4)
        ->ok_rows->toBe(2)
        ->error_rows->toBe(2)
        ->and($errors)->toHaveCount(2)
        ->and($errors[0])->row_number->toBe(3)->message->toBe('Status de pedido desconhecido: "extraviado".')
        ->and($errors[0]->row_data)->toMatchArray(['order_code' => 'PED-201', 'status' => 'extraviado'])
        ->and($errors[1])->row_number->toBe(4)->message->toBe('Quantidade inválida: "dois".')
        ->and(Order::pluck('order_code')->sort()->values()->all())->toBe(['PED-200', 'PED-203']);
});

test('wrong header fails without writing orders', function () {
    $import = runImportJob(pendingImportOf('cabecalho-invalido.xlsx'));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::FAILED)
        ->failure_message->toStartWith('Cabeçalho da planilha inválido: colunas ausentes: order_code, sold_at')
        ->finished_at->not->toBeNull()
        ->and(Order::count())->toBe(0);
});

test('marketplace without importer fails with a clear message', function () {
    $marketplace = Marketplace::create(['name' => 'Magalu', 'slug' => 'magalu', 'is_active' => true]);
    $account = MarketplaceAccount::factory()->create(['marketplace_id' => $marketplace->id]);

    $import = runImportJob(pendingImportOf('pedidos-validos.xlsx', $account));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::FAILED)
        ->failure_message->toBe('Importador ainda não disponível para Magalu.')
        ->and(Order::count())->toBe(0);
});

test('unexpected exception fails with the message and keeps the orders already committed', function () {
    app()->bind(OrderUpsertService::class, fn () => new class(app(OrderAllocator::class), app(OrderItemCostingService::class)) extends OrderUpsertService
    {
        private int $calls = 0;

        public function upsert(MarketplaceAccount $account, ImportedOrder $importedOrder, Import $import): Order
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('Falha simulada');
            }

            return parent::upsert($account, $importedOrder, $import);
        }
    });

    $import = runImportJob(pendingImportOf('pedidos-validos.xlsx'));

    expect($import)
        ->importStatus->slug->toBe(ImportStatus::FAILED)
        ->failure_message->toBe('Erro inesperado ao processar a planilha: Falha simulada')
        ->finished_at->not->toBeNull()
        ->and(Order::pluck('order_code')->all())->toBe(['PED-100'])
        ->and(OrderItem::count())->toBe(2);
});

test('job is unique per import so the same import is never queued twice', function () {
    Queue::fake();
    $import = Import::factory()->create();
    $otherImport = Import::factory()->create();

    ProcessOrderImport::dispatch($import);
    ProcessOrderImport::dispatch($import);
    ProcessOrderImport::dispatch($otherImport);

    expect(new ProcessOrderImport($import))->toBeInstanceOf(ShouldBeUnique::class)
        ->uniqueId()->toBe((string) $import->id);
    Queue::assertPushed(ProcessOrderImport::class, 2);
});
