<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasCompetenceMonth;
use Carbon\CarbonImmutable;
use Database\Factories\FixedExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property CarbonImmutable $competence_month
 * @property int $expense_category_id
 * @property string $description
 * @property string $amount
 * @property bool $is_recurring
 * @property int|null $copied_from_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ExpenseCategory $expenseCategory
 * @property-read FixedExpense|null $copiedFrom
 * @property-read Collection<int, FixedExpense> $copies
 */
#[Fillable(['competence_month', 'expense_category_id', 'description', 'amount', 'is_recurring', 'copied_from_id'])]
class FixedExpense extends Model
{
    /** @use HasFactory<FixedExpenseFactory> */
    use AuditsChanges, HasCompetenceMonth, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_recurring' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'competence_month' => 'date',
            'amount' => 'decimal:2',
            'is_recurring' => 'boolean',
        ];
    }

    /**
     * Get the category of the expense.
     *
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    /**
     * Get the recurring expense this one was copied from.
     *
     * @return BelongsTo<FixedExpense, $this>
     */
    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(FixedExpense::class, 'copied_from_id');
    }

    /**
     * Get the expenses copied from this one into later competences.
     *
     * @return HasMany<FixedExpense, $this>
     */
    public function copies(): HasMany
    {
        return $this->hasMany(FixedExpense::class, 'copied_from_id');
    }
}
