<?php

namespace App\Actions\Imports;

use App\Jobs\ProcessOrderImport;
use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\MarketplaceAccount;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Starts an orders import (US-3.1): stores the uploaded spreadsheet in
 * `storage/app/private/imports/{id}.xlsx`, records the `pendente` import for the user and account
 * and queues {@see ProcessOrderImport}. Only active accounts and active import types are accepted.
 */
class StartOrderImport
{
    /**
     * Directory of the stored spreadsheets on the `local` disk.
     */
    public const string DIRECTORY = 'imports';

    /**
     * @throws ValidationException when the account or the import type is inactive.
     */
    public function handle(User $user, MarketplaceAccount $account, UploadedFile $file, string $importTypeSlug = ImportType::ORDERS): Import
    {
        $importType = ImportType::fromSlug($importTypeSlug);

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                'marketplace_account_id' => 'A conta selecionada está inativa e não aceita importações.',
            ]);
        }

        if (! $importType->is_active || $importType->slug !== ImportType::ORDERS) {
            throw ValidationException::withMessages([
                'import_type' => "O tipo de importação {$importType->name} ainda não está disponível.",
            ]);
        }

        $import = DB::transaction(function () use ($user, $account, $file, $importType): Import {
            $import = Import::create([
                'user_id' => $user->id,
                'marketplace_account_id' => $account->id,
                'import_type_id' => $importType->id,
                'import_status_id' => ImportStatus::fromSlug(ImportStatus::PENDING)->id,
                'file_path' => self::DIRECTORY.'/pending.xlsx',
                'original_filename' => $file->getClientOriginalName(),
            ]);

            $path = $file->storeAs(self::DIRECTORY, "{$import->id}.xlsx", 'local');

            if ($path === false) {
                throw new RuntimeException('Não foi possível armazenar a planilha enviada.');
            }

            $import->update(['file_path' => $path]);

            return $import;
        });

        ProcessOrderImport::dispatch($import);

        return $import;
    }
}
