<?php

namespace Database\Factories;

use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use Database\Factories\Concerns\GeneratesDecimals;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FixedExpense>
 */
class FixedExpenseFactory extends Factory
{
    use GeneratesDecimals;

    /**
     * Define the model's default state (a one-off expense of a recent competence).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competence_month' => now()->startOfMonth()->subMonths(fake()->numberBetween(0, 11))->toDateString(),
            'expense_category_id' => fn (): int => ExpenseCategory::fromSlug(fake()->randomElement([
                ExpenseCategory::RENT,
                ExpenseCategory::SALARIES,
                ExpenseCategory::PRO_LABORE,
                ExpenseCategory::ACCOUNTING,
                ExpenseCategory::SOFTWARE_SUBSCRIPTIONS,
                ExpenseCategory::OTHER,
            ]))->id,
            'description' => rtrim(fake()->sentence(3), '.'),
            'amount' => $this->money(10000, 1000000),
            'is_recurring' => false,
            'copied_from_id' => null,
        ];
    }

    /**
     * Indicate that the expense repeats every month.
     */
    public function recurring(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_recurring' => true,
        ]);
    }
}
