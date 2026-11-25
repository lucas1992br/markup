<?php

use App\Actions\Imports\ReprocessImport;
use App\Actions\Imports\StartOrderImport;
use App\Jobs\ProcessOrderImport;
use App\Models\Import;
use App\Models\ImportError;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\MarketplaceAccount;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Imports\FixtureSpreadsheet;

beforeEach(function () {
    Storage::fake('local');
});

function uploadedOrdersSpreadsheet(string $fixtureFile = 'pedidos-validos.xlsx'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('vendas-marco.xlsx', file_get_contents(FixtureSpreadsheet::path($fixtureFile)));
}

function startOrderImport(?MarketplaceAccount $account = null, string $importTypeSlug = ImportType::ORDERS): Import
{
    return app(StartOrderImport::class)->handle(
        User::factory()->create(),
        $account ?? MarketplaceAccount::factory()->create(),
        uploadedOrdersSpreadsheet(),
        $importTypeSlug,
    );
}

test('starting an import stores the file, creates a pending orders import and dispatches the job', function () {
    Queue::fake();
    $user = User::factory()->create();
    $account = MarketplaceAccount::factory()->create();

    $import = app(StartOrderImport::class)->handle($user, $account, uploadedOrdersSpreadsheet());

    expect($import->fresh())
        ->user_id->toBe($user->id)
        ->marketplace_account_id->toBe($account->id)
        ->importType->slug->toBe(ImportType::ORDERS)
        ->importStatus->slug->toBe(ImportStatus::PENDING)
        ->file_path->toBe("imports/{$import->id}.xlsx")
        ->original_filename->toBe('vendas-marco.xlsx');
    Storage::disk('local')->assertExists("imports/{$import->id}.xlsx");
    Queue::assertPushed(ProcessOrderImport::class, fn (ProcessOrderImport $job): bool => $job->import->is($import));
});

test('inactive account is rejected', function () {
    Queue::fake();

    expect(fn () => startOrderImport(MarketplaceAccount::factory()->inactive()->create()))
        ->toThrow(ValidationException::class, 'A conta selecionada está inativa e não aceita importações.')
        ->and(Import::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('inactive payouts import type is rejected', function () {
    Queue::fake();

    expect(fn () => startOrderImport(importTypeSlug: ImportType::PAYOUTS))
        ->toThrow(ValidationException::class, 'O tipo de importação Repasses ainda não está disponível.')
        ->and(Import::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('reprocessing clears the previous errors and counters and dispatches the job again', function () {
    $import = Import::factory()->create([
        'import_status_id' => ImportStatus::fromSlug(ImportStatus::COMPLETED_WITH_ERRORS)->id,
        'total_rows' => 4,
        'ok_rows' => 2,
        'error_rows' => 2,
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);
    ImportError::factory()->count(2)->for($import)->create();
    Storage::disk('local')->put($import->file_path, file_get_contents(FixtureSpreadsheet::path('pedidos-validos.xlsx')));
    Queue::fake();

    app(ReprocessImport::class)->handle($import);

    expect($import->fresh())
        ->importStatus->slug->toBe(ImportStatus::PENDING)
        ->total_rows->toBe(0)
        ->ok_rows->toBe(0)
        ->error_rows->toBe(0)
        ->started_at->toBeNull()
        ->finished_at->toBeNull()
        ->and(ImportError::count())->toBe(0);
    Queue::assertPushed(ProcessOrderImport::class, fn (ProcessOrderImport $job): bool => $job->import->is($import));
});

test('reprocessing an import being processed is blocked', function () {
    Queue::fake();
    $import = Import::factory()->processing()->create();
    ImportError::factory()->for($import)->create();

    expect(fn () => app(ReprocessImport::class)->handle($import))
        ->toThrow(ValidationException::class, 'A importação está em processamento e não pode ser reprocessada agora.')
        ->and($import->fresh()->importStatus->slug)->toBe(ImportStatus::PROCESSING)
        ->and(ImportError::count())->toBe(1);
    Queue::assertNothingPushed();
});

test('reprocessing twice keeps the number of orders', function () {
    $import = startOrderImport();

    expect($import->fresh()->importStatus->slug)->toBe(ImportStatus::COMPLETED)
        ->and(Order::count())->toBe(3);

    app(ReprocessImport::class)->handle($import->fresh());
    app(ReprocessImport::class)->handle($import->fresh());

    expect($import->fresh())
        ->importStatus->slug->toBe(ImportStatus::COMPLETED)
        ->ok_rows->toBe(4)
        ->and(Order::count())->toBe(3)
        ->and(Order::where('import_id', $import->id)->count())->toBe(3);
});
