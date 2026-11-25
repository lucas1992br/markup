<?php

namespace App\Livewire\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Decimal;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Order detail (`orders.show`, permission `view-orders`): read-only summary of the order and its
 * items with product (or "não vinculado", linking to the pending SKUs screen), quantity, unit
 * price, gross amount, allocated fees/shipping/discounts and net amount (US-5.1).
 *
 * Cost snapshot, tax and contribution margin are only rendered for users with `view-margins`;
 * a linked item whose margin is still null shows that the competence parameters are missing.
 *
 * @property-read bool $canViewMargins
 * @property-read string|null $marginTotal
 * @property-read bool $hasPendingMargins
 */
#[Title('Detalhes do pedido')]
class Show extends Component
{
    /** Shown on linked items whose margin awaits the pricing parameters of the competence. */
    public const string PENDING_PARAMETERS_MESSAGE = 'MC pendente — cadastre os parâmetros da competência';

    #[Locked]
    public Order $order;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(Order $order): void
    {
        $this->authorize('view-orders');

        $this->order = $order->load(['marketplaceAccount.marketplace', 'orderStatus', 'items' => fn ($items) => $items->with('product')->orderBy('id')]);
    }

    /**
     * Whether the user may see costs, taxes and contribution margins.
     */
    #[Computed]
    public function canViewMargins(): bool
    {
        return (bool) auth()->user()?->can('view-margins');
    }

    /**
     * Sum of the items' contribution margins already calculated; null when none is (or the user
     * may not see margins).
     */
    #[Computed]
    public function marginTotal(): ?string
    {
        if (! $this->canViewMargins) {
            return null;
        }

        $margins = $this->order->items->pluck('contribution_margin')->filter(fn (?string $margin): bool => $margin !== null);

        return $margins->isEmpty() ? null : Decimal::money(Decimal::add(...$margins->all()));
    }

    /**
     * Whether some item has no contribution margin yet (unlinked or awaiting parameters).
     */
    #[Computed]
    public function hasPendingMargins(): bool
    {
        return $this->order->items->contains(fn (OrderItem $item): bool => $item->contribution_margin === null);
    }

    /**
     * Item table headers; cost, tax and MC columns only exist for users with `view-margins`.
     *
     * @return list<array{index: string, label: string}>
     */
    #[Computed]
    public function headers(): array
    {
        $headers = [
            ['index' => 'product', 'label' => 'Produto'],
            ['index' => 'quantity', 'label' => 'Qtd.'],
            ['index' => 'unit_price', 'label' => 'Preço unit.'],
            ['index' => 'gross_amount', 'label' => 'Valor bruto'],
            ['index' => 'allocated_fees', 'label' => 'Tarifas (rateio)'],
            ['index' => 'allocated_shipping', 'label' => 'Frete (rateio)'],
            ['index' => 'allocated_discounts', 'label' => 'Descontos (rateio)'],
            ['index' => 'net_amount', 'label' => 'Líquido'],
        ];

        if ($this->canViewMargins) {
            array_push(
                $headers,
                ['index' => 'unit_cost', 'label' => 'Custo unit. (snapshot)'],
                ['index' => 'packaging_cost', 'label' => 'Embalagem'],
                ['index' => 'tax_amount', 'label' => 'Imposto'],
                ['index' => 'contribution_margin', 'label' => 'MC'],
            );
        }

        return $headers;
    }

    public function render(): View
    {
        $this->order->loadMissing(['marketplaceAccount.marketplace', 'orderStatus', 'items.product']);

        return view('livewire.orders.show');
    }
}
