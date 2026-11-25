<?php

namespace App\Jobs;

use App\Imports\Contracts\MarketplaceImporter;
use App\Imports\Data\ParsedRow;
use App\Imports\Exceptions\ImporterNotAvailableException;
use App\Imports\Exceptions\InvalidImportLayoutException;
use App\Imports\ImporterRegistry;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Imports\OrderUpsertService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Processes an orders spreadsheet (Workflow 3): marks the import as `processando`, validates the
 * header, streams the rows upserting each order in its own transaction and logging the invalid rows
 * in `import_errors` without aborting, then finishes as `concluida`, `concluida_com_erros` or
 * `falhou` (unknown layout, no importer or unexpected exception — orders already committed stay).
 *
 * Never runs twice at the same time for the same import (unique by `import_id`).
 */
class ProcessOrderImport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Rows processed between two saves of the import counters (progress shown on screen).
     */
    private const int PROGRESS_EVERY = 25;

    /**
     * A failed import is reprocessed by the user, never retried automatically.
     */
    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * Seconds the uniqueness lock is kept when the job never releases it (worker crash).
     */
    public int $uniqueFor = 3600;

    public function __construct(public Import $import) {}

    /**
     * Unique per import, so the same spreadsheet is never processed in parallel.
     */
    public function uniqueId(): string
    {
        return (string) $this->import->id;
    }

    /**
     * Execute the job.
     */
    public function handle(ImporterRegistry $registry, OrderUpsertService $upsertService): void
    {
        $import = $this->import->loadMissing(['importStatus', 'marketplaceAccount.marketplace']);

        if ($import->importStatus->slug !== ImportStatus::PENDING) {
            return;
        }

        $import->fill(['total_rows' => 0, 'ok_rows' => 0, 'error_rows' => 0, 'failure_message' => null]);
        $import->markAs(ImportStatus::PROCESSING);

        try {
            $importer = $registry->forAccount($import->marketplaceAccount);
            $path = $this->spreadsheetPath($import);

            $importer->validateHeader($importer->readHeader($path));
            $this->processRows($import, $importer, $path, $upsertService);
        } catch (InvalidImportLayoutException|ImporterNotAvailableException $exception) {
            $this->markFailed($import, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($import, 'Erro inesperado ao processar a planilha: '.$exception->getMessage());

            return;
        }

        $import->markAs($import->error_rows > 0 ? ImportStatus::COMPLETED_WITH_ERRORS : ImportStatus::COMPLETED);
    }

    /**
     * Handle a job the worker could not finish (timeout, crash): the import must not stay `processando`.
     */
    public function failed(?Throwable $exception): void
    {
        $import = $this->import->fresh(['importStatus']);

        if ($import !== null && ! $import->isFinal()) {
            $this->markFailed($import, 'O processamento da planilha foi interrompido: '.($exception?->getMessage() ?? 'erro desconhecido').'.');
        }
    }

    /**
     * Stream the parsed rows, writing the valid orders and logging the rejected rows.
     */
    private function processRows(Import $import, MarketplaceImporter $importer, string $path, OrderUpsertService $upsertService): void
    {
        $processed = 0;

        foreach ($importer->parse($path) as $row) {
            $this->processRow($import, $row, $upsertService);

            if (++$processed % self::PROGRESS_EVERY === 0) {
                $import->save();
            }
        }
    }

    /**
     * Write one parsed order, or log the error when the row (or its order) cannot be imported.
     */
    private function processRow(Import $import, ParsedRow $row, OrderUpsertService $upsertService): void
    {
        if ($row->failed()) {
            $this->recordError($import, $row, (string) $row->error);

            return;
        }

        try {
            $upsertService->upsert($import->marketplaceAccount, $row->order, $import);
        } catch (KitWithoutComponentsException $exception) {
            $this->recordError($import, $row, $exception->getMessage());

            return;
        }

        $import->total_rows += $row->lineCount;
        $import->ok_rows += $row->lineCount;
    }

    /**
     * Log the rejected row and count its lines as errors.
     */
    private function recordError(Import $import, ParsedRow $row, string $message): void
    {
        $import->errors()->create([
            'row_number' => $row->rowNumber,
            'message' => $message,
            'row_data' => $row->rowData,
        ]);

        $import->total_rows += $row->lineCount;
        $import->error_rows += $row->lineCount;
    }

    /**
     * Absolute path of the stored spreadsheet.
     *
     * @throws InvalidImportLayoutException when the file is no longer stored.
     */
    private function spreadsheetPath(Import $import): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($import->file_path)) {
            throw new InvalidImportLayoutException('Arquivo da planilha não encontrado para processamento.');
        }

        return $disk->path($import->file_path);
    }

    /**
     * Finish the import as `falhou` with the reason shown to the user.
     */
    private function markFailed(Import $import, string $message): void
    {
        $import->failure_message = $message;
        $import->markAs(ImportStatus::FAILED);
    }
}
