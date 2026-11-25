<?php

namespace App\Livewire\Orders;

use App\Livewire\Concerns\WithReportFilters;
use App\Livewire\Concerns\WithTableControls;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Support\Filters\AccountFilter;
use App\Support\Filters\PeriodFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Orders (`orders.index`, permission `view-orders`): read-only `x-table` of the imported orders
 * with sale date, account, code, status, gross amount, fees, shipping and expected net amount,
 * plus the order contribution margin (sum of its items) for users with `view-margins` (US-5.1).
 *
 * Filters combine marketplace/account, status, sale period (defaults to the current month) and
 * a search by order code; the table is sortable and paginated.
 *
 * @property-read bool $canViewMargins
 * @property-read LengthAwarePaginator<int, Order> $rows
 */
#[Title('Pedidos')]
class Index extends Component
{
    use WithReportFilters, WithTableControls;

    /** Status filter (order_statuses.id); null means every status. */
    public ?int $status = null;

    /**
     * Authorize the page on the server, in addition to the route middleware.
     */
    public function mount(): void
    {
        $this->authorize('view-orders');
    }

    /**
     * Go back to the first page whenever a filter changes.
     */
    public function updated(string $property): void
    {
        if (in_array(explode('.', $property)[0], ['status', 'period', 'account'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Whether the user may see contribution margins.
     */
    #[Computed]
    public function canViewMargins(): bool
    {
        return (bool) auth()->user()?->can('view-margins');
    }

    /**
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        $columns = ['sold_at', 'order_code', 'gross_amount', 'fees', 'seller_shipping', 'expected_net_amount'];

        if ($this->canViewMargins) {
            $columns[] = 'contribution_margin_total';
        }

        return $columns;
    }

    /**
     * Most recent sales first.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => 'sold_at', 'direction' => 'desc'];
    }

    /**
     * Table headers; the MC column only exists for users with `view-margins`.
     *
     * @return list<array{index: string, label: string, sortable?: bool}>
     */
    #[Computed]
    public function headers(): array
    {
        $headers = [
            ['index' => 'sold_at', 'label' => 'Data'],
            ['index' => 'account', 'label' => 'Conta', 'sortable' => false],
            ['index' => 'order_code', 'label' => 'Código'],
            ['index' => 'status', 'label' => 'Status', 'sortable' => false],
            ['index' => 'gross_amount', 'label' => 'Valor bruto'],
            ['index' => 'fees', 'label' => 'Tarifas'],
            ['index' => 'seller_shipping', 'label' => 'Frete'],
            ['index' => 'expected_net_amount', 'label' => 'Líquido previsto'],
        ];

        if ($this->canViewMargins) {
            $headers[] = ['index' => 'contribution_margin_total', 'label' => 'MC'];
        }

        $headers[] = ['index' => 'action', 'label' => '', 'sortable' => false];

        return $headers;
    }

    /**
     * Order statuses offered by the status filter.
     *
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return array_values(OrderStatus::query()
            ->orderBy('id')
            ->get()
            ->map(fn (OrderStatus $status): array => ['label' => $status->name, 'value' => $status->id])
            ->all());
    }

    /**
     * Orders of the current page matching the filters.
     *
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        [$from, $to] = PeriodFilter::bounds($this->period);

        $query = Order::query()
            ->with(['marketplaceAccount.marketplace', 'orderStatus'])
            ->soldBetween($from, $to)
            ->when($this->status !== null, fn (Builder $query) => $query->where('order_status_id', $this->status))
            ->when($this->canViewMargins, fn (Builder $query) => $query
                ->withSum('items as contribution_margin_total', 'contribution_margin')
                ->withCount(['items as pending_margin_items_count' => fn (Builder $items) => $items->whereNull('contribution_margin')]));

        AccountFilter::apply($query, $this->account);

        $this->applySearch($query, ['order_code']);

        return $this->applySorting($query)
            ->orderByDesc('id')
            ->paginate($this->quantity)
            ->withQueryString();
    }

    public function render(): View
    {
        return view('livewire.orders.index');
    }
}
