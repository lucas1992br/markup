<?php

namespace App\Services\Profitability;

use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Profitability report of a period (US-5.2, US-5.3, Workflow 5), aggregated in SQL from
 * `orders`/`order_items` only — marketplace fees and fixed expenses registered in the system
 * never take part in it.
 *
 * - SKU lines (by SKU and by SKU × marketplace) use the linked items whose contribution margin is
 *   already calculated; unlinked items and items "aguardando parâmetros" are left out and counted
 *   by {@see pending()}.
 * - Gross and net amounts count only orders that generate revenue: a canceled/returned order adds
 *   0 to them while its items add `−allocated_return_cost` to the margin.
 * - Weighted averages: `MC/unit = Σ MC ÷ Σ units`, `MC% = Σ MC ÷ Σ gross`.
 * - Account totals of gross and net amounts come from the orders themselves, so they match the sum
 *   of the imported orders of the period (including orders with unlinked items).
 *
 * Every method takes the inclusive period bounds and the account ids to restrict to (`null` = all).
 */
class ProfitabilityReport
{
    /**
     * Gross amount of the item, counted only when its order generates revenue.
     */
    private const string ITEM_GROSS = 'case when order_statuses.generates_revenue then order_items.gross_amount else 0 end';

    /**
     * Net amount of the item, counted only when its order generates revenue.
     */
    private const string ITEM_NET = 'case when order_statuses.generates_revenue then order_items.net_amount else 0 end';

    /**
     * SQL expression of each column the SKU lines may be sorted by.
     *
     * @var array<string, string>
     */
    public const array SORT_EXPRESSIONS = [
        'sku' => 'products.sku',
        'name' => 'products.name',
        'units' => 'sum(order_items.quantity)',
        'gross_amount' => 'sum('.self::ITEM_GROSS.')',
        'net_amount' => 'sum('.self::ITEM_NET.')',
        'contribution_margin_total' => 'sum(order_items.contribution_margin)',
        'margin_per_unit' => 'sum(order_items.contribution_margin) / nullif(sum(order_items.quantity), 0)',
        'margin_rate' => 'sum(order_items.contribution_margin) / nullif(sum('.self::ITEM_GROSS.'), 0)',
    ];

    public function __construct(private readonly WeightedAverages $weightedAverages) {}

    /**
     * One line per SKU, sorted by the given column (see {@see SORT_EXPRESSIONS}; unknown columns
     * fall back to the MC total). Rows without the sorted value come last.
     *
     * @param  list<int>|null  $accountIds
     * @return Collection<int, SkuProfitability>
     */
    public function bySku(
        CarbonInterface $from,
        CarbonInterface $to,
        ?array $accountIds = null,
        string $sortColumn = 'contribution_margin_total',
        string $direction = 'desc',
        ?int $limit = null,
    ): Collection {
        $expression = self::SORT_EXPRESSIONS[$sortColumn] ?? self::SORT_EXPRESSIONS['contribution_margin_total'];
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        $query = $this->skuLines($from, $to, $accountIds)
            ->groupBy('products.id', 'products.sku', 'products.name')
            ->orderByRaw("{$expression} {$direction} nulls last")
            ->orderBy('products.sku')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit));

        return $query->get()->map(fn (stdClass $row): SkuProfitability => $this->toSkuProfitability($row));
    }

    /**
     * One line per SKU × marketplace, ordered by SKU and marketplace name.
     *
     * @param  list<int>|null  $accountIds
     * @return Collection<int, SkuProfitability>
     */
    public function bySkuAndMarketplace(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): Collection
    {
        return $this->skuLines($from, $to, $accountIds)
            ->join('marketplace_accounts', 'marketplace_accounts.id', '=', 'orders.marketplace_account_id')
            ->join('marketplaces', 'marketplaces.id', '=', 'marketplace_accounts.marketplace_id')
            ->addSelect(['marketplaces.id as marketplace_id', 'marketplaces.name as marketplace_name'])
            ->groupBy('products.id', 'products.sku', 'products.name', 'marketplaces.id', 'marketplaces.name')
            ->orderBy('products.sku')
            ->orderBy('marketplaces.name')
            ->get()
            ->map(fn (stdClass $row): SkuProfitability => $this->toSkuProfitability($row));
    }

    /**
     * Contribution margin and weighted MC% of each marketplace, ordered by name.
     *
     * @param  list<int>|null  $accountIds
     * @return Collection<int, MarketplaceProfitability>
     */
    public function byMarketplace(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): Collection
    {
        return $this->marginItems($from, $to, $accountIds)
            ->join('marketplace_accounts', 'marketplace_accounts.id', '=', 'orders.marketplace_account_id')
            ->join('marketplaces', 'marketplaces.id', '=', 'marketplace_accounts.marketplace_id')
            ->select(['marketplaces.id as marketplace_id', 'marketplaces.name as marketplace_name'])
            ->selectRaw('sum('.self::ITEM_GROSS.') as gross_amount')
            ->selectRaw('sum(order_items.contribution_margin) as contribution_margin_total')
            ->groupBy('marketplaces.id', 'marketplaces.name')
            ->orderBy('marketplaces.name')
            ->get()
            ->map(fn (stdClass $row): MarketplaceProfitability => new MarketplaceProfitability(
                marketplaceId: (int) $row->marketplace_id,
                marketplaceName: (string) $row->marketplace_name,
                grossAmount: $this->money($row->gross_amount),
                contributionMarginTotal: $this->money($row->contribution_margin_total),
                marginRate: $this->weightedAverages->marginRateFromTotals($this->money($row->contribution_margin_total), $this->money($row->gross_amount)),
            ));
    }

    /**
     * Totals of each account with orders in the period, ordered by marketplace and store name.
     *
     * @param  list<int>|null  $accountIds
     * @return Collection<int, AccountProfitability>
     */
    public function accountTotals(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): Collection
    {
        return $this->ordersWithMargin($from, $to, $accountIds)
            ->join('marketplace_accounts', 'marketplace_accounts.id', '=', 'orders.marketplace_account_id')
            ->join('marketplaces', 'marketplaces.id', '=', 'marketplace_accounts.marketplace_id')
            ->select([
                'marketplace_accounts.id as account_id',
                'marketplace_accounts.store_name',
                'marketplaces.name as marketplace_name',
            ])
            ->selectRaw('count(*) as orders_count')
            ->selectRaw('sum(case when order_statuses.generates_revenue then orders.gross_amount else 0 end) as gross_amount')
            ->selectRaw('sum(case when order_statuses.generates_revenue then orders.expected_net_amount else 0 end) as net_amount')
            ->selectRaw('sum(order_margins.contribution_margin_total) as contribution_margin_total')
            ->groupBy('marketplace_accounts.id', 'marketplace_accounts.store_name', 'marketplaces.name')
            ->orderBy('marketplaces.name')
            ->orderBy('marketplace_accounts.store_name')
            ->get()
            ->map(fn (stdClass $row): AccountProfitability => new AccountProfitability(
                accountId: (int) $row->account_id,
                storeName: (string) $row->store_name,
                marketplaceName: (string) $row->marketplace_name,
                ordersCount: (int) $row->orders_count,
                grossAmount: $this->money($row->gross_amount),
                netAmount: $this->money($row->net_amount),
                contributionMarginTotal: $this->money($row->contribution_margin_total),
            ));
    }

    /**
     * Totals of the period over every selected account.
     *
     * @param  list<int>|null  $accountIds
     */
    public function totals(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): ProfitabilityTotals
    {
        $row = $this->ordersWithMargin($from, $to, $accountIds)
            ->selectRaw('sum(case when order_statuses.generates_revenue then orders.gross_amount else 0 end) as gross_amount')
            ->selectRaw('sum(case when order_statuses.generates_revenue then orders.expected_net_amount else 0 end) as net_amount')
            ->selectRaw('sum(order_margins.contribution_margin_total) as contribution_margin_total')
            ->first();

        $marginItems = $this->marginItems($from, $to, $accountIds)
            ->selectRaw('sum('.self::ITEM_GROSS.') as gross_amount')
            ->selectRaw('sum(order_items.contribution_margin) as contribution_margin_total')
            ->first();

        return new ProfitabilityTotals(
            grossAmount: $this->money($row?->gross_amount),
            netAmount: $this->money($row?->net_amount),
            contributionMarginTotal: $this->money($row?->contribution_margin_total),
            marginRate: $this->weightedAverages->marginRateFromTotals(
                $this->money($marginItems?->contribution_margin_total),
                $this->money($marginItems?->gross_amount),
            ),
        );
    }

    /**
     * Items of the period left out of the SKU lines: unlinked and "aguardando parâmetros".
     *
     * @param  list<int>|null  $accountIds
     */
    public function pending(CarbonInterface $from, CarbonInterface $to, ?array $accountIds = null): PendingProfitability
    {
        $row = $this->periodItems($from, $to, $accountIds)
            ->selectRaw('sum(case when order_items.product_id is null then 1 else 0 end) as unlinked_count')
            ->selectRaw('sum(case when order_items.product_id is null then '.self::ITEM_GROSS.' else 0 end) as unlinked_gross')
            ->selectRaw('sum(case when order_items.product_id is not null and order_items.contribution_margin is null then 1 else 0 end) as awaiting_count')
            ->selectRaw('sum(case when order_items.product_id is not null and order_items.contribution_margin is null then '.self::ITEM_GROSS.' else 0 end) as awaiting_gross')
            ->first();

        return new PendingProfitability(
            unlinkedItemsCount: (int) ($row->unlinked_count ?? 0),
            unlinkedGrossAmount: $this->money($row?->unlinked_gross),
            awaitingParametersItemsCount: (int) ($row->awaiting_count ?? 0),
            awaitingParametersGrossAmount: $this->money($row?->awaiting_gross),
        );
    }

    /**
     * Items of the orders sold in the period (with their order status), restricted to the accounts.
     *
     * @param  list<int>|null  $accountIds
     */
    private function periodItems(CarbonInterface $from, CarbonInterface $to, ?array $accountIds): Builder
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('order_statuses', 'order_statuses.id', '=', 'orders.order_status_id')
            ->whereBetween('orders.sold_at', [$from->toDateString(), $to->toDateString()])
            ->when($accountIds !== null, fn (Builder $query) => $query->whereIn('orders.marketplace_account_id', $accountIds));
    }

    /**
     * Linked items of the period whose contribution margin is already calculated.
     *
     * @param  list<int>|null  $accountIds
     */
    private function marginItems(CarbonInterface $from, CarbonInterface $to, ?array $accountIds): Builder
    {
        return $this->periodItems($from, $to, $accountIds)
            ->whereNotNull('order_items.product_id')
            ->whereNotNull('order_items.contribution_margin');
    }

    /**
     * Base select of the SKU lines (to be grouped by the caller).
     *
     * @param  list<int>|null  $accountIds
     */
    private function skuLines(CarbonInterface $from, CarbonInterface $to, ?array $accountIds): Builder
    {
        return $this->marginItems($from, $to, $accountIds)
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->select(['products.id as product_id', 'products.sku', 'products.name'])
            ->selectRaw('sum(order_items.quantity) as units')
            ->selectRaw('sum('.self::ITEM_GROSS.') as gross_amount')
            ->selectRaw('sum('.self::ITEM_NET.') as net_amount')
            ->selectRaw('sum(order_items.contribution_margin) as contribution_margin_total');
    }

    /**
     * Orders of the period (with their status) joined to the MC sum of their items.
     *
     * @param  list<int>|null  $accountIds
     */
    private function ordersWithMargin(CarbonInterface $from, CarbonInterface $to, ?array $accountIds): Builder
    {
        $orderMargins = DB::table('order_items')
            ->select('order_id')
            ->selectRaw('sum(contribution_margin) as contribution_margin_total')
            ->groupBy('order_id');

        return DB::table('orders')
            ->join('order_statuses', 'order_statuses.id', '=', 'orders.order_status_id')
            ->leftJoinSub($orderMargins, 'order_margins', fn (JoinClause $join) => $join->on('order_margins.order_id', '=', 'orders.id'))
            ->whereBetween('orders.sold_at', [$from->toDateString(), $to->toDateString()])
            ->when($accountIds !== null, fn (Builder $query) => $query->whereIn('orders.marketplace_account_id', $accountIds));
    }

    /**
     * Build a SKU line from an aggregated row.
     */
    private function toSkuProfitability(stdClass $row): SkuProfitability
    {
        $units = (int) $row->units;
        $margin = $this->money($row->contribution_margin_total);
        $gross = $this->money($row->gross_amount);

        return new SkuProfitability(
            productId: (int) $row->product_id,
            sku: (string) $row->sku,
            name: (string) $row->name,
            units: $units,
            grossAmount: $gross,
            netAmount: $this->money($row->net_amount),
            contributionMarginTotal: $margin,
            marginPerUnit: $this->weightedAverages->marginPerUnitFromTotals($margin, $units),
            marginRate: $this->weightedAverages->marginRateFromTotals($margin, $gross),
            marketplaceId: isset($row->marketplace_id) ? (int) $row->marketplace_id : null,
            marketplaceName: isset($row->marketplace_name) ? (string) $row->marketplace_name : null,
        );
    }

    /**
     * Normalize an SQL sum (null when there are no rows) to a 2-place money string.
     */
    private function money(mixed $value): string
    {
        return Decimal::money($value === null ? '0' : (string) $value);
    }
}
