<?php

namespace App\Livewire\Forms;

use App\Models\MarketplaceAccount;
use App\Models\MarketplaceFee;
use App\Support\Decimal;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of the fees of a store account from a given date on: commission typed
 * as a percentage (0–100, stored as a 4-place fraction: 16 → 0.1600), fixed fee and average
 * shipping (money, ≥ 0) and `effective_from`, unique per account.
 */
class FeeForm extends Form
{
    /** Fee being edited; null while creating. */
    public ?MarketplaceFee $fee = null;

    public ?int $marketplace_account_id = null;

    /** Commission as typed by the user, in percent (e.g. "16" or "16,5"). */
    public string $commission_percent = '';

    public string $fixed_fee = '0';

    public string $average_shipping = '0';

    /** Date (Y-m-d) from which these fees apply. */
    public ?string $effective_from = null;

    /**
     * Fill the form with an existing fee for editing.
     */
    public function setFee(MarketplaceFee $fee): void
    {
        $this->resetErrorBag();

        $this->fee = $fee;
        $this->marketplace_account_id = $fee->marketplace_account_id;
        $this->commission_percent = $this->trimZeros(Decimal::money(Decimal::mul($fee->commission_rate, '100')));
        $this->fixed_fee = $fee->fixed_fee;
        $this->average_shipping = $fee->average_shipping;
        $this->effective_from = $fee->effective_from->toDateString();
    }

    /**
     * Clear the form for a new fee, optionally preselecting the account.
     */
    public function resetForCreation(?int $accountId = null): void
    {
        $this->resetErrorBag();
        $this->reset();

        $this->marketplace_account_id = $accountId;
        $this->effective_from = today()->toDateString();
    }

    /**
     * Whether the form edits an existing fee.
     */
    public function isEditing(): bool
    {
        return $this->fee !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'marketplace_account_id' => ['required', 'integer', Rule::exists(MarketplaceAccount::class, 'id')],
            'commission_percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'fixed_fee' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'average_shipping' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique(MarketplaceFee::class, 'effective_from')
                    ->where('marketplace_account_id', $this->marketplace_account_id)
                    ->ignore($this->fee?->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'effective_from.unique' => 'Já existe uma taxa desta conta vigente a partir desta data. Edite a existente ou escolha outra data.',
            'commission_percent.between' => 'A comissão deve estar entre 0 e 100%.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'marketplace_account_id' => 'conta',
            'commission_percent' => 'comissão',
            'fixed_fee' => 'tarifa fixa',
            'average_shipping' => 'frete médio',
            'effective_from' => 'vigente desde',
        ];
    }

    /**
     * Validate and persist the fee (create or update).
     */
    public function save(): MarketplaceFee
    {
        $this->commission_percent = $this->normalizeNumber($this->commission_percent);
        $this->fixed_fee = $this->normalizeNumber($this->fixed_fee);
        $this->average_shipping = $this->normalizeNumber($this->average_shipping);

        $this->validate();

        $fee = $this->fee ?? new MarketplaceFee;

        $fee->fill([
            'marketplace_account_id' => $this->marketplace_account_id,
            'commission_rate' => Decimal::percent(Decimal::div($this->commission_percent, '100')),
            'fixed_fee' => Decimal::money($this->fixed_fee),
            'average_shipping' => Decimal::money($this->average_shipping),
            'effective_from' => $this->effective_from,
        ])->save();

        $this->setFee($fee->refresh());

        return $fee;
    }

    /**
     * Accept Brazilian input ("1.234,56") as well as plain decimals ("1234.56").
     */
    private function normalizeNumber(string $value): string
    {
        $value = str_replace(' ', '', trim($value));

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return $value;
    }

    /**
     * Drop trailing zeros of a decimal string for display in the input ("16.00" → "16").
     */
    private function trimZeros(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
