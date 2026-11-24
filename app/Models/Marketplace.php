<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, MarketplaceAccount> $marketplaceAccounts
 */
#[Fillable(['name', 'slug', 'is_active'])]
class Marketplace extends LookupModel
{
    public const string MERCADO_LIVRE = 'mercado_livre';

    public const string SHOPEE = 'shopee';

    public const string TIKTOK_SHOP = 'tiktok_shop';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the store accounts of this marketplace.
     *
     * @return HasMany<MarketplaceAccount, $this>
     */
    public function marketplaceAccounts(): HasMany
    {
        return $this->hasMany(MarketplaceAccount::class);
    }
}
