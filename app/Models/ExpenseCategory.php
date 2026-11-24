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
 * @property-read Collection<int, FixedExpense> $fixedExpenses
 */
#[Fillable(['name', 'slug', 'is_active'])]
class ExpenseCategory extends LookupModel
{
    public const string RENT = 'aluguel';

    public const string SALARIES = 'salarios';

    public const string PRO_LABORE = 'pro_labore';

    public const string ACCOUNTING = 'contabilidade';

    public const string SOFTWARE_SUBSCRIPTIONS = 'software_assinaturas';

    public const string OTHER = 'outros';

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
     * Get the fixed expenses of this category.
     *
     * @return HasMany<FixedExpense, $this>
     */
    public function fixedExpenses(): HasMany
    {
        return $this->hasMany(FixedExpense::class);
    }
}
