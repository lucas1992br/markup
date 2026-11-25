<?php

namespace App\Livewire\Forms;

use App\Actions\Imports\StartOrderImport;
use App\Models\Import;
use App\Models\MarketplaceAccount;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

/**
 * "Nova importação" form: an active marketplace account and the `.xlsx` orders spreadsheet
 * (up to 20 MB). Saving hands the file over to {@see StartOrderImport}, which queues the processing.
 */
class ImportForm extends Form
{
    /** Maximum spreadsheet size, in kilobytes (20 MB). */
    public const int MAX_FILE_SIZE_KB = 20480;

    public ?int $marketplace_account_id = null;

    /** Spreadsheet uploaded through `x-upload`. */
    public ?TemporaryUploadedFile $file = null;

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'marketplace_account_id' => [
                'required',
                'integer',
                Rule::exists(MarketplaceAccount::class, 'id')->where('is_active', true),
            ],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.self::MAX_FILE_SIZE_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'marketplace_account_id.exists' => 'Selecione uma conta ativa.',
            'file.mimes' => 'Envie uma planilha no formato .xlsx.',
            'file.max' => 'A planilha deve ter no máximo 20 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'marketplace_account_id' => 'conta',
            'file' => 'arquivo',
        ];
    }

    /**
     * Clear the form for a new upload.
     */
    public function resetForCreation(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    /**
     * Validate the form and start the import for the given user.
     */
    public function submit(User $user, StartOrderImport $startOrderImport): Import
    {
        $this->validate();

        /** @var TemporaryUploadedFile $file */
        $file = $this->file;

        return $startOrderImport->handle(
            $user,
            MarketplaceAccount::query()->findOrFail($this->marketplace_account_id),
            $file,
        );
    }
}
