<?php

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasCompetenceMonth;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PricingParameterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property CarbonImmutable $competence_month
 * @property string $fixed_expense_rate
 * @property string|null $calculated_fixed_expense_rate
 * @property bool $is_fixed_expense_rate_manual
 * @property string $tax_rate
 * @property string $other_variable_expense_rate
 * @property string $target_margin_rate
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'competence_month',
    'fixed_expense_rate',
    'calculated_fixed_expense_rate',
    'is_fixed_expense_rate_manual',
    'tax_rate',
    'other_variable_expense_rate',
    'target_margin_rate',
])]
class PricingParameter extends Model
{
    /** @use HasFactory<PricingParameterFactory> */
    use AuditsChanges, HasCompetenceMonth, HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_fixed_expense_rate_manual' => false,
        'other_variable_expense_rate' => '0.0000',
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
            'fixed_expense_rate' => 'decimal:4',
            'calculated_fixed_expense_rate' => 'decimal:4',
            'is_fixed_expense_rate_manual' => 'boolean',
            'tax_rate' => 'decimal:4',
            'other_variable_expense_rate' => 'decimal:4',
            'target_margin_rate' => 'decimal:4',
        ];
    }

    /**
     * Find the parameters of the competence (month) containing the given date, if registered.
     */
    public static function findForCompetence(CarbonInterface $month): ?self
    {
        return static::query()->forCompetence($month)->first();
    }
}
