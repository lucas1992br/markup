<?php

namespace App\Services\Pricing;

use App\Models\FixedExpense;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Copies the recurring fixed expenses of a competence into the following one (US-6.2).
 *
 * Each copy keeps category, description, amount and the recurring flag, and points back to its
 * source through `copied_from_id`. Sources already copied into the target competence are skipped
 * (unique `competence_month, copied_from_id`), so running it again never duplicates expenses.
 */
class RecurringExpenseCopier
{
    /**
     * Copy the recurring expenses of the given month into the next one, returning how many were copied.
     */
    public function copyToNextMonth(CarbonInterface $month): int
    {
        $source = $month->copy()->startOfMonth();
        $target = $source->copy()->addMonthNoOverflow();

        return DB::transaction(function () use ($source, $target): int {
            $alreadyCopied = FixedExpense::query()
                ->forCompetence($target)
                ->whereNotNull('copied_from_id')
                ->pluck('copied_from_id');

            $recurring = FixedExpense::query()
                ->forCompetence($source)
                ->where('is_recurring', true)
                ->whereNotIn('id', $alreadyCopied)
                ->orderBy('id')
                ->get();

            foreach ($recurring as $expense) {
                FixedExpense::query()->create([
                    'competence_month' => $target->toDateString(),
                    'expense_category_id' => $expense->expense_category_id,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'is_recurring' => true,
                    'copied_from_id' => $expense->id,
                ]);
            }

            return $recurring->count();
        });
    }
}
