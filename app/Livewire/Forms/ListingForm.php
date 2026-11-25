<?php

namespace App\Livewire\Forms;

use App\Models\Listing;
use App\Models\MarketplaceAccount;
use App\Models\Product;
use App\Support\Decimal;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of a listing: product, store account, listing code, platform SKU, optional
 * variation and optional current price (money ≥ 0). The combination account + code + variation
 * is unique (an empty variation counts as one value).
 *
 * Saving a listing that matches pending order items links them through the `ListingObserver`.
 */
class ListingForm extends Form
{
    /** Listing being edited; null while creating. */
    public ?Listing $listing = null;

    public ?int $product_id = null;

    public ?int $marketplace_account_id = null;

    public string $listing_code = '';

    public string $marketplace_sku = '';

    public string $variation = '';

    /** Current price as typed by the user ("129,90" or "129.90"); empty when unknown. */
    public string $current_price = '';

    /**
     * Fill the form with an existing listing for editing.
     */
    public function setListing(Listing $listing): void
    {
        $this->resetErrorBag();

        $this->listing = $listing;
        $this->product_id = $listing->product_id;
        $this->marketplace_account_id = $listing->marketplace_account_id;
        $this->listing_code = $listing->listing_code;
        $this->marketplace_sku = (string) $listing->marketplace_sku;
        $this->variation = $listing->variation;
        $this->current_price = (string) $listing->current_price;
    }

    /**
     * Clear the form for a new listing, optionally prefilled (e.g. from a pending SKU group).
     *
     * @param  array{product_id?: int|null, marketplace_account_id?: int|null, listing_code?: string, marketplace_sku?: string, variation?: string}  $defaults
     */
    public function resetForCreation(array $defaults = []): void
    {
        $this->resetErrorBag();
        $this->reset();

        $this->fill($defaults);
    }

    /**
     * Whether the form edits an existing listing.
     */
    public function isEditing(): bool
    {
        return $this->listing !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists(Product::class, 'id')],
            'marketplace_account_id' => ['required', 'integer', Rule::exists(MarketplaceAccount::class, 'id')],
            'listing_code' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Listing::class, 'listing_code')
                    ->where('marketplace_account_id', $this->marketplace_account_id)
                    ->where('variation', $this->variation)
                    ->ignore($this->listing?->id),
            ],
            'marketplace_sku' => ['nullable', 'string', 'max:255'],
            'variation' => ['present', 'string', 'max:255'],
            'current_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'listing_code.unique' => 'Já existe um anúncio desta conta com este código e variação.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'product_id' => 'produto',
            'marketplace_account_id' => 'conta',
            'listing_code' => 'código do anúncio',
            'marketplace_sku' => 'SKU da plataforma',
            'variation' => 'variação',
            'current_price' => 'preço atual',
        ];
    }

    /**
     * Validate and persist the listing (create or update).
     */
    public function save(): Listing
    {
        $this->listing_code = trim($this->listing_code);
        $this->marketplace_sku = trim($this->marketplace_sku);
        $this->variation = trim($this->variation);
        $this->current_price = $this->normalizeNumber($this->current_price);

        $this->validate();

        $listing = $this->listing ?? new Listing;

        $listing->fill([
            'product_id' => $this->product_id,
            'marketplace_account_id' => $this->marketplace_account_id,
            'listing_code' => $this->listing_code,
            'marketplace_sku' => $this->marketplace_sku === '' ? null : $this->marketplace_sku,
            'variation' => $this->variation,
            'current_price' => $this->current_price === '' ? null : Decimal::money($this->current_price),
        ])->save();

        return $listing;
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
}
