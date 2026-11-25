<?php

namespace App\Livewire\Pricing\Parameters;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PricingParameter;
use App\Services\Pricing\FixedExpenseRateBasis;
use App\Services\Pricing\FixedExpenseRateCalculator;
use App\Services\Pricing\PricingParameterService;
use App\Support\Decimal;
use App\Support\Filters\PeriodFilter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pricing parameters per competence (`pricing.parameters.index`, permission
 * `manage-pricing-parameters`): calculated DF% with its basis (total expenses, months used and
 * average revenue), the "definir DF% manualmente" toggle, tax %, other variable expenses % and
 * target margin %, all typed from 0 to 100, plus the list of registered competences.
 *
 * Persistence, validation and the tax/margin recalculation live in {@see PricingParameterService}.
 *
 * @property-read PricingParameter|null $parameters
 * @property-read FixedExpenseRateBasis $basis
 * @property-read Collection<int, PricingParameter> $registered
 */
#[Title('Parâmetros de precificação')]
class Index extends Component
{
    use InteractsWithToasts;

    /** Selected competence (`Y-m`). */
    #[Url]
    public string $competence = '';

    public bool $is_fixed_expense_rate_manual = false;

    /** Percentages as typed (0–100, e.g. "6" or "6,5"). */
    public string $manual_fixed_expense_percent = '';

    public string $tax_percent = '';

    public string $other_variable_expense_percent = '0';

    public string $target_margin_percent = '';

    /**
     * Authorize the page on the server and load the parameters of the current competence.
     */
    public function mount(): void
    {
        $this->authorize('manage-pricing-parameters');

        $this->competence = $this->competenceMonth()->format('Y-m');
        $this->loadParameters();
    }

    /**
     * Load the parameters of the newly selected competence.
     */
    public function updatedCompetence(): void
    {
        $this->competence = $this->competenceMonth()->format('Y-m');
        $this->loadParameters();
    }

    /**
     * Select a registered competence from the list.
     */
    public function selectCompetence(string $competence): void
    {
        $this->competence = $competence;
        $this->updatedCompetence();
    }

    /**
     * Save the parameters of the selected competence.
     */
    public function save(PricingParameterService $service): void
    {
        $this->authorize('manage-pricing-parameters');

        $this->resetErrorBag();

        $isNew = $this->parameters === null;

        $service->save($this->competenceMonth(), [
            'is_fixed_expense_rate_manual' => $this->is_fixed_expense_rate_manual,
            'manual_fixed_expense_percent' => $this->normalizeNumber($this->manual_fixed_expense_percent),
            'tax_percent' => $this->normalizeNumber($this->tax_percent),
            'other_variable_expense_percent' => $this->normalizeNumber($this->other_variable_expense_percent),
            'target_margin_percent' => $this->normalizeNumber($this->target_margin_percent),
        ]);

        unset($this->parameters, $this->registered, $this->basis);
        $this->loadParameters();

        $this->toastSuccess($isNew ? 'Parâmetros cadastrados.' : 'Parâmetros atualizados.');
    }

    /**
     * First day of the selected competence.
     */
    public function competenceMonth(): CarbonImmutable
    {
        return PeriodFilter::competenceMonth($this->competence);
    }

    /**
     * Saved parameters of the selected competence, if any.
     */
    #[Computed]
    public function parameters(): ?PricingParameter
    {
        return PricingParameter::findForCompetence($this->competenceMonth());
    }

    /**
     * Calculated DF% of the selected competence and its basis.
     */
    #[Computed]
    public function basis(): FixedExpenseRateBasis
    {
        return app(FixedExpenseRateCalculator::class)->basis($this->competenceMonth());
    }

    /**
     * Registered competences, most recent first.
     *
     * @return Collection<int, PricingParameter>
     */
    #[Computed]
    public function registered(): Collection
    {
        return PricingParameter::query()->orderByDesc('competence_month')->get();
    }

    /**
     * Table headers of the registered competences.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        return [
            ['index' => 'competence_month', 'label' => 'Competência', 'sortable' => false],
            ['index' => 'fixed_expense_rate', 'label' => 'DF%', 'sortable' => false],
            ['index' => 'tax_rate', 'label' => 'Imposto', 'sortable' => false],
            ['index' => 'other_variable_expense_rate', 'label' => 'Outras DV', 'sortable' => false],
            ['index' => 'target_margin_rate', 'label' => 'Margem desejada', 'sortable' => false],
            ['index' => 'action', 'label' => '', 'sortable' => false],
        ];
    }

    /**
     * Fill the inputs from the saved parameters of the competence, or clear them for a new one.
     */
    private function loadParameters(): void
    {
        $this->resetErrorBag();
        unset($this->parameters, $this->basis);

        $parameters = $this->parameters;

        if ($parameters === null) {
            $this->reset('is_fixed_expense_rate_manual', 'manual_fixed_expense_percent', 'tax_percent', 'other_variable_expense_percent', 'target_margin_percent');
            $this->is_fixed_expense_rate_manual = ! $this->basis->isAvailable();

            return;
        }

        $this->is_fixed_expense_rate_manual = $parameters->is_fixed_expense_rate_manual;
        $this->manual_fixed_expense_percent = $parameters->is_fixed_expense_rate_manual ? $this->toPercent($parameters->fixed_expense_rate) : '';
        $this->tax_percent = $this->toPercent($parameters->tax_rate);
        $this->other_variable_expense_percent = $this->toPercent($parameters->other_variable_expense_rate);
        $this->target_margin_percent = $this->toPercent($parameters->target_margin_rate);
    }

    /**
     * Stored fraction → percentage for the input ("0.0650" → "6.5").
     */
    private function toPercent(string $fraction): string
    {
        $percent = Decimal::money(Decimal::mul($fraction, '100'));

        return str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent;
    }

    /**
     * Accept Brazilian input ("6,5") as well as plain decimals ("6.5"); blank becomes null.
     */
    private function normalizeNumber(string $value): ?string
    {
        $value = str_replace([' ', '%'], '', trim($value));

        if ($value === '') {
            return null;
        }

        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        }

        return $value;
    }

    public function render(): View
    {
        return view('livewire.pricing.parameters.index');
    }
}
