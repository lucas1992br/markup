<?php

namespace App\Livewire\Pricing\Expenses;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Forms\ExpenseForm;
use App\Models\ExpenseCategory;
use App\Models\FixedExpense;
use App\Services\Pricing\RecurringExpenseCopier;
use App\Support\Decimal;
use App\Support\Filters\PeriodFilter;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Fixed expenses per competence (`pricing.expenses.index`, permission `manage-expenses`):
 * competence picker, `x-table` of the month's expenses with the month total and the subtotal
 * per category, the create/edit modal (`ExpenseForm`), deletion and the "Copiar recorrentes
 * para o próximo mês" action, both confirmed through `x-dialog`.
 *
 * Fixed expenses only feed the DF% of the pricing parameters; they never enter the contribution margin.
 *
 * @property-read Collection<int, FixedExpense> $expenses
 * @property-read list<array{category: string, total: string}> $subtotals
 * @property-read string $total
 */
#[Title('Despesas fixas')]
class Index extends Component
{
    use InteractsWithToasts;

    /** Selected competence (`Y-m`). */
    #[Url]
    public string $competence = '';

    /** Whether the create/edit modal is open. */
    public bool $expenseModal = false;

    public ExpenseForm $form;

    /**
     * Authorize the page on the server and default the competence to the current month.
     */
    public function mount(): void
    {
        $this->authorize('manage-expenses');

        $this->competence = $this->competenceMonth()->format('Y-m');
    }

    /**
     * Normalize the competence whenever the picker changes.
     */
    public function updatedCompetence(): void
    {
        $this->competence = $this->competenceMonth()->format('Y-m');
    }

    /**
     * Open the modal to create an expense in the selected competence.
     */
    public function create(): void
    {
        $this->authorize('manage-expenses');

        $this->form->resetForCreation();
        $this->expenseModal = true;
    }

    /**
     * Open the modal to edit the given expense.
     */
    public function edit(int $expenseId): void
    {
        $this->authorize('manage-expenses');

        $this->form->setExpense(FixedExpense::query()->findOrFail($expenseId));
        $this->expenseModal = true;
    }

    /**
     * Create or update the expense from the modal.
     */
    public function save(): void
    {
        $this->authorize('manage-expenses');

        $isEditing = $this->form->isEditing();

        $this->form->save($this->competenceMonth());

        $this->expenseModal = false;
        $this->form->resetForCreation();
        $this->forgetComputed();

        $this->toastSuccess($isEditing ? 'Despesa atualizada.' : 'Despesa cadastrada.');
    }

    /**
     * Ask for confirmation before deleting the expense.
     */
    public function confirmDelete(int $expenseId): void
    {
        $this->authorize('manage-expenses');

        $expense = FixedExpense::query()->findOrFail($expenseId);

        $this->dialog()
            ->question('Excluir despesa?', "A despesa \"{$expense->description}\" será excluída definitivamente.")
            ->confirm('Excluir', 'delete', $expense->id)
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Delete the expense after the `x-dialog` confirmation; copies made from it lose the link to the origin.
     */
    public function delete(int $expenseId): void
    {
        $this->authorize('manage-expenses');

        $expense = FixedExpense::query()->findOrFail($expenseId);
        $expense->copies()->update(['copied_from_id' => null]);
        $expense->delete();
        $this->forgetComputed();

        $this->toastSuccess('Despesa excluída.');
    }

    /**
     * Ask for confirmation before copying the recurring expenses into the next competence.
     */
    public function confirmCopyRecurring(): void
    {
        $this->authorize('manage-expenses');

        $month = $this->competenceMonth();
        $next = Format::competence($month->addMonthNoOverflow());

        $this->dialog()
            ->question(
                'Copiar recorrentes para o próximo mês?',
                'As despesas recorrentes de '.Format::competence($month)." serão copiadas para {$next} com os mesmos valores. Despesas já copiadas não são duplicadas.",
            )
            ->confirm('Copiar', 'copyRecurring')
            ->cancel('Cancelar')
            ->send();
    }

    /**
     * Copy the recurring expenses of the selected competence into the next one.
     */
    public function copyRecurring(): void
    {
        $this->authorize('manage-expenses');

        $month = $this->competenceMonth();
        $copied = app(RecurringExpenseCopier::class)->copyToNextMonth($month);
        $next = Format::competence($month->addMonthNoOverflow());

        $this->toastSuccess(match ($copied) {
            0 => "Nenhuma despesa copiada para {$next}: as recorrentes já foram copiadas.",
            1 => "1 despesa copiada para {$next}.",
            default => "{$copied} despesas copiadas para {$next}.",
        });
    }

    /**
     * First day of the selected competence.
     */
    public function competenceMonth(): CarbonImmutable
    {
        return PeriodFilter::competenceMonth($this->competence);
    }

    /**
     * Table headers.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'category', 'label' => 'Categoria', 'sortable' => false],
            ['index' => 'description', 'label' => 'Descrição', 'sortable' => false],
            ['index' => 'amount', 'label' => 'Valor', 'sortable' => false],
            ['index' => 'is_recurring', 'label' => 'Recorrente', 'sortable' => false],
            ['index' => 'action', 'label' => '', 'sortable' => false],
        ];
    }

    /**
     * Expenses of the selected competence, grouped visually by category.
     *
     * @return Collection<int, FixedExpense>
     */
    #[Computed]
    public function expenses(): Collection
    {
        return FixedExpense::query()
            ->forCompetence($this->competenceMonth())
            ->with('expenseCategory')
            ->join('expense_categories', 'expense_categories.id', '=', 'fixed_expenses.expense_category_id')
            ->orderBy('expense_categories.name')
            ->orderBy('fixed_expenses.description')
            ->select('fixed_expenses.*')
            ->get();
    }

    /**
     * Subtotal of the selected competence per category (summed by the database).
     *
     * @return list<array{category: string, total: string}>
     */
    #[Computed]
    public function subtotals(): array
    {
        return array_values(FixedExpense::query()
            ->forCompetence($this->competenceMonth())
            ->join('expense_categories', 'expense_categories.id', '=', 'fixed_expenses.expense_category_id')
            ->groupBy('expense_categories.name')
            ->orderBy('expense_categories.name')
            ->selectRaw('expense_categories.name as category, sum(fixed_expenses.amount) as total')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['category' => (string) $row->category, 'total' => Decimal::money((string) $row->total)])
            ->all());
    }

    /**
     * Total of the selected competence (summed by the database).
     */
    #[Computed]
    public function total(): string
    {
        return Decimal::money((string) FixedExpense::query()->forCompetence($this->competenceMonth())->sum('amount'));
    }

    /**
     * Active categories offered by the form.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function categoryOptions(): array
    {
        return array_values(ExpenseCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (ExpenseCategory $category): array => ['label' => $category->name, 'value' => $category->id])
            ->all());
    }

    /**
     * Drop the cached lists after a change.
     */
    private function forgetComputed(): void
    {
        unset($this->expenses, $this->subtotals, $this->total);
    }

    public function render(): View
    {
        return view('livewire.pricing.expenses.index');
    }
}
