<?php

namespace App\Services\Pricing;

use App\Models\PricingParameter;
use App\Services\Profitability\OrderItemCostingService;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the pricing parameters of a competence (US-6.3).
 *
 * Percentages arrive as typed on screen (0–100) and are stored as 4-place fractions (6 → 0.0600).
 * The calculated DF% ({@see FixedExpenseRateCalculator}) is always refreshed; the effective DF% is
 * the manual one when `is_fixed_expense_rate_manual`, otherwise the calculated one. Without revenue
 * history the calculated DF% is unavailable and the manual value becomes mandatory.
 *
 * Creating the competence or changing its `tax_rate` recalculates tax and contribution margin of
 * the items sold in it ({@see OrderItemCostingService::recalculateTaxForCompetence()}).
 */
class PricingParameterService
{
    public const string NO_HISTORY_MESSAGE = 'Sem faturamento anterior — informe o DF% manualmente.';

    public function __construct(
        private readonly FixedExpenseRateCalculator $rateCalculator,
        private readonly OrderItemCostingService $costingService,
    ) {}

    /**
     * Validate and persist the parameters of the competence of the given month.
     *
     * @param  array{
     *     is_fixed_expense_rate_manual?: bool,
     *     manual_fixed_expense_percent?: string|int|null,
     *     tax_percent?: string|int|null,
     *     other_variable_expense_percent?: string|int|null,
     *     target_margin_percent?: string|int|null,
     * }  $data
     *
     * @throws ValidationException
     */
    public function save(CarbonInterface $month, array $data): PricingParameter
    {
        $competence = CarbonImmutable::instance($month)->startOfMonth();
        $calculatedRate = $this->rateCalculator->calculate($competence);
        $isManual = (bool) ($data['is_fixed_expense_rate_manual'] ?? false) || $calculatedRate === null;

        $percentRules = ['numeric', 'decimal:0,2', 'between:0,100'];

        $validated = Validator::make($data, [
            'manual_fixed_expense_percent' => [$isManual ? 'required' : 'nullable', ...$percentRules],
            'tax_percent' => ['required', ...$percentRules],
            'other_variable_expense_percent' => ['required', ...$percentRules],
            'target_margin_percent' => ['required', ...$percentRules],
        ], [
            'manual_fixed_expense_percent.required' => $calculatedRate === null
                ? self::NO_HISTORY_MESSAGE
                : 'Informe o DF% manual.',
        ], [
            'manual_fixed_expense_percent' => 'DF% manual',
            'tax_percent' => 'imposto',
            'other_variable_expense_percent' => 'outras despesas variáveis',
            'target_margin_percent' => 'margem desejada',
        ])->validate();

        return DB::transaction(function () use ($competence, $calculatedRate, $isManual, $validated): PricingParameter {
            $parameters = PricingParameter::findForCompetence($competence)
                ?? new PricingParameter(['competence_month' => $competence->toDateString()]);

            $isNew = ! $parameters->exists;
            $previousTaxRate = $parameters->tax_rate;
            $taxRate = $this->toFraction($validated['tax_percent']);

            $parameters->fill([
                'calculated_fixed_expense_rate' => $calculatedRate,
                'is_fixed_expense_rate_manual' => $isManual,
                'fixed_expense_rate' => $isManual
                    ? $this->toFraction($validated['manual_fixed_expense_percent'])
                    : $calculatedRate,
                'tax_rate' => $taxRate,
                'other_variable_expense_rate' => $this->toFraction($validated['other_variable_expense_percent']),
                'target_margin_rate' => $this->toFraction($validated['target_margin_percent']),
            ])->save();

            if ($isNew || Decimal::compare($previousTaxRate, $taxRate) !== 0) {
                $this->costingService->recalculateTaxForCompetence($competence);
            }

            return $parameters;
        });
    }

    /**
     * Convert a typed percentage (0–100) into the stored 4-place fraction.
     */
    private function toFraction(string|int $percent): string
    {
        return Decimal::percent(Decimal::div((string) $percent, '100'));
    }
}
