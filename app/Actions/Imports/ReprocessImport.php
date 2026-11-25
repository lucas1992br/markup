<?php

namespace App\Actions\Imports;

use App\Jobs\ProcessOrderImport;
use App\Models\Import;
use App\Models\ImportStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Reprocesses an import with the same stored spreadsheet (US-3.4): clears the previous errors and
 * counters, moves it back to `pendente` and queues it again. Orders are upserted, so reprocessing
 * never duplicates them. An import being processed cannot be reprocessed.
 */
class ReprocessImport
{
    /**
     * @throws ValidationException when the import is being processed or its file is gone.
     */
    public function handle(Import $import): Import
    {
        $import->loadMissing('importStatus');

        if ($import->importStatus->slug === ImportStatus::PROCESSING) {
            throw ValidationException::withMessages([
                'import' => 'A importação está em processamento e não pode ser reprocessada agora.',
            ]);
        }

        if (! Storage::disk('local')->exists($import->file_path)) {
            throw ValidationException::withMessages([
                'import' => 'O arquivo original da importação não foi encontrado.',
            ]);
        }

        DB::transaction(function () use ($import): void {
            $import->errors()->delete();

            $import->fill([
                'total_rows' => 0,
                'ok_rows' => 0,
                'error_rows' => 0,
                'failure_message' => null,
                'started_at' => null,
                'finished_at' => null,
            ]);

            $import->markAs(ImportStatus::PENDING);
        });

        ProcessOrderImport::dispatch($import);

        return $import;
    }
}
