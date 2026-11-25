<?php

namespace App\Services\Profitability;

use App\Models\OrderItem;
use App\Models\PricingParameter;
use App\Services\Costs\KitWithoutComponentsException;
use App\Services\Costs\ProductCostResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the cost snapshot, tax and contribution margin of order items.
 *
 * - Linked item: `unit_cost` (cost in force on `orders.sold_at`, kits summing their components) and
 *   `packaging_cost` are copied once — only while still `null`, which includes items recreated by an
 *   import — and never recalculated when the product cost changes afterwards. Tax and margin use the
 *   `tax_rate` of the `pricing_parameters` of the sale competence.
 * - Provisional rule: without parameters for the competence, `tax_amount` and `contribution_margin`
 *   stay `null` (item "aguardando parâmetros") until the parameters are saved and
 *   {@see self::recalculateTaxForCompetence()} runs.
 * - Unlinked item: snapshot, tax and margin are all `null`.
 */
class OrderItemCostingService
{
    public function __construct(
        private readonly ProductCostResolver $costResolver,
        private readonly ContributionMarginCalculator $calculator,
    ) {}

    /**
     * Snapshot the cost and compute tax and margin of the item, persisting it.
     *
     * @throws KitWithoutComponentsException when the linked product is a kit without components.
     */
    public function apply(OrderItem $item): OrderItem
    {
        if ($item->product_id === null) {
            $item->fill([
                'unit_cost' => null,
                'packaging_cost' => null,
                'tax_amount' => null,
                'contribution_margin' => null,
            ])->save();

            return $item;
        }

        $order = $item->order;

        if ($item->unit_cost === null || $item->packaging_cost === null) {
            $product = $item->product;

            $item->unit_cost = $this->costResolver->costAt($product, $order->sold_at);
            $item->packaging_cost = $this->costResolver->packagingCost($product);
        }

        $this->fillMargin($item, PricingParameter::findForCompetence($order->sold_at));

        $item->save();

        return $item;
    }

    /**
     * Recalculate tax and margin of every linked item sold in the competence of the given month
     * with its current `tax_rate`, keeping the cost snapshot untouched. Returns how many items
     * were recalculated.
     */
    public function recalculateTaxForCompetence(CarbonInterface $month): int
    {
        $parameters = PricingParameter::findForCompetence($month);
        $recalculated = 0;

        DB::transaction(function () use ($month, $parameters, &$recalculated): void {
            OrderItem::query()
                ->linked()
                ->whereHas('order', fn (Builder $order) => $order->soldBetween(
                    $month->copy()->startOfMonth(),
                    $month->copy()->endOfMonth(),
                ))
                ->with('order.orderStatus')
                ->chunkById(500, function (Collection $items) use ($parameters, &$recalculated): void {
                    foreach ($items as $item) {
                        $this->fillMargin($item, $parameters);
                        $item->save();
                        $recalculated++;
                    }
                });
        });

        return $recalculated;
    }

    /**
     * Fill tax and margin from the snapshot and the competence parameters, or `null` when the
     * parameters or the snapshot are missing.
     */
    private function fillMargin(OrderItem $item, ?PricingParameter $parameters): void
    {
        if ($parameters === null || $item->unit_cost === null || $item->packaging_cost === null) {
            $item->tax_amount = null;
            $item->contribution_margin = null;

            return;
        }

        $margin = $this->calculator->forItem(
            grossAmount: $item->gross_amount,
            netAmount: $item->net_amount,
            quantity: $item->quantity,
            unitCost: $item->unit_cost,
            packagingCost: $item->packaging_cost,
            taxRate: $parameters->tax_rate,
            generatesRevenue: $item->order->orderStatus->generates_revenue,
            allocatedReturnCost: $item->allocated_return_cost,
        );

        $item->tax_amount = $margin->taxAmount;
        $item->contribution_margin = $margin->contributionMargin;
    }
}
