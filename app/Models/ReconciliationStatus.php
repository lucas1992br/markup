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
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Order> $orders
 */
#[Fillable(['name', 'slug'])]
class ReconciliationStatus extends LookupModel
{
    public const string PENDING = 'pendente';

    public const string RECONCILED = 'conciliado';

    public const string DIVERGENT = 'divergente';

    public const string NOT_CREDITED = 'nao_creditado';

    /**
     * Get the orders in this reconciliation status.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
