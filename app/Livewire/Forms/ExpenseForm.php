<?php

namespace App\Livewire\Forms;

use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Create/edit form of a fixed expense of a competence: active category, description,
 * amount (money, > 0, accepting "1.234,56") and the recurring flag.
 */
class ExpenseForm extends Form
{
    /** Expense being edited; null while creating. */
    public ?FixedExpense $expense = null;

    public ?int $expense_category_id = null;

    public string $description = '';

    /** Amount as typed by the user (e.g. "1.234,56" or "1234.56"). */
    public string $amount = '';

    public bool $is_recurring = false;

    /**
     * Fill the form with an existing expense for editing.
     */
    public function setExpense(FixedExpense $expense): void
    {
        $this->resetErrorBag();

        $this->expense = $expense;
        $this->expense_category_id = $expense->expense_category_id;
        $this->description = $expense->description;
        $this->amount = $expense->amount;
        $this->is_recurring = $expense->is_recurring;
    }

    /**
     * Clear the form for a new expense.
     */
    public function resetForCreation(): void
    {
        $this->resetErrorBag();
        $this->reset();
    }

    /**
     * Whether the form edits an existing expense.
     */
    public function isEditing(): bool
    {
        return $this->expense !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'expense_category_id' => [
                'required',
                'integer',
                Rule::exists(ExpenseCategory::class, 'id')->where('is_active', true),
            ],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'is_recurring' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'amount.gt' => 'O valor deve ser maior que zero.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'expense_category_id' => 'categoria',
            'description' => 'descrição',
            'amount' => 'valor',
            'is_recurring' => 'recorrente',
        ];
    }

    /**
     * Validate and persist the expense; new expenses go into the given competence.
     */
    public function save(CarbonInterface $competence): FixedExpense
    {
        $this->amount = $this->normalizeNumber($this->amount);

        $this->validate();

        $expense = $this->expense ?? new FixedExpense(['competence_month' => $competence->toDateString()]);

        $expense->fill([
            'expense_category_id' => $this->expense_category_id,
            'description' => trim($this->description),
            'amount' => Decimal::money($this->amount),
            'is_recurring' => $this->is_recurring,
        ])->save();

        return $expense;
    }

    /**
     * Accept Brazilian input ("1.234,56") as well as plain decimals ("1234.56").
     */
    private function normalizeNumber(string $value): string
    {
        $value = str_replace(' ', '', trim($value));

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return $value;
    }
}
