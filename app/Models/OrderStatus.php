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
 * @property bool $generates_revenue
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Order> $orders
 */
#[Fillable(['name', 'slug', 'generates_revenue'])]
class OrderStatus extends LookupModel
{
    public const string PAID = 'pago';

    public const string SHIPPED = 'enviado';

    public const string DELIVERED = 'entregue';

    public const string CANCELED = 'cancelado';

    public const string RETURNED = 'devolvido';

    /**
     * Every seeded status slug, usable without touching the database (e.g. to validate imported data).
     *
     * @var list<string>
     */
    public const array SLUGS = [
        self::PAID,
        self::SHIPPED,
        self::DELIVERED,
        self::CANCELED,
        self::RETURNED,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'generates_revenue' => 'boolean',
        ];
    }

    /**
     * Get the orders in this status.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
