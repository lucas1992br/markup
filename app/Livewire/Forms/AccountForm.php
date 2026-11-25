<?php

namespace App\Livewire\Forms;

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of a marketplace store account: marketplace, store name (unique per
 * marketplace — the same name on different marketplaces is allowed) and active flag.
 */
class AccountForm extends Form
{
    /** Account being edited; null while creating. */
    public ?MarketplaceAccount $account = null;

    /** Marketplace id (one of the three seeded marketplaces). */
    public ?int $marketplace_id = null;

    public string $store_name = '';

    public bool $is_active = true;

    /**
     * Fill the form with an existing account for editing.
     */
    public function setAccount(MarketplaceAccount $account): void
    {
        $this->resetErrorBag();

        $this->account = $account;
        $this->marketplace_id = $account->marketplace_id;
        $this->store_name = $account->store_name;
        $this->is_active = $account->is_active;
    }

    /**
     * Clear the form for a new account.
     */
    public function resetForCreation(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    /**
     * Whether the form edits an existing account.
     */
    public function isEditing(): bool
    {
        return $this->account !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'marketplace_id' => ['required', 'integer', Rule::exists(Marketplace::class, 'id')],
            'store_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(MarketplaceAccount::class, 'store_name')
                    ->where('marketplace_id', $this->marketplace_id)
                    ->ignore($this->account?->id),
            ],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'store_name.unique' => 'Já existe uma conta com este nome neste marketplace.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'marketplace_id' => 'marketplace',
            'store_name' => 'nome da loja',
            'is_active' => 'ativo',
        ];
    }

    /**
     * Validate and persist the account (create or update).
     */
    public function save(): MarketplaceAccount
    {
        $this->store_name = trim($this->store_name);

        $this->validate();

        $account = $this->account ?? new MarketplaceAccount;

        $account->fill([
            'marketplace_id' => $this->marketplace_id,
            'store_name' => $this->store_name,
            'is_active' => $this->is_active,
        ])->save();

        $this->setAccount($account);

        return $account;
    }
}
