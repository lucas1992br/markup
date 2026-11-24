<?php

namespace Database\Factories;

use App\Models\PricingParameter;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PricingParameter>
 */
class PricingParameterFactory extends Factory
{
    use GeneratesDecimals;

    /**
     * Define the model's default state (one record per competence month).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competence_month' => now()->startOfMonth()->subMonths(fake()->unique()->numberBetween(0, 239))->toDateString(),
            'fixed_expense_rate' => $this->rate(500, 2000),
            'calculated_fixed_expense_rate' => null,
            'is_fixed_expense_rate_manual' => false,
            'tax_rate' => $this->rate(400, 1200),
            'other_variable_expense_rate' => $this->rate(0, 300),
            'target_margin_rate' => $this->rate(1000, 2500),
        ];
    }
}
