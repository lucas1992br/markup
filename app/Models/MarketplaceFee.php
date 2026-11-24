<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\MarketplaceFeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $marketplace_account_id
 * @property string $commission_rate
 * @property string $fixed_fee
 * @property string $average_shipping
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MarketplaceAccount $marketplaceAccount
 */
#[Fillable(['marketplace_account_id', 'commission_rate', 'fixed_fee', 'average_shipping', 'effective_from'])]
class MarketplaceFee extends Model
{
    /** @use HasFactory<MarketplaceFeeFactory> */
    use AuditsChanges, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'fixed_fee' => '0.00',
        'average_shipping' => '0.00',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'commission_rate' => 'decimal:4',
            'fixed_fee' => 'decimal:2',
            'average_shipping' => 'decimal:2',
            'effective_from' => 'date',
        ];
    }

    /**
     * Get the store account these fees apply to.
     *
     * @return BelongsTo<MarketplaceAccount, $this>
     */
    public function marketplaceAccount(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAccount::class);
    }
}
