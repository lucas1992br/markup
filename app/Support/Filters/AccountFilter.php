<?php

namespace App\Support\Filters;

use App\Models\Marketplace;
use App\Models\MarketplaceAccount;
use Illuminate\Database\Eloquent\Builder;

/**
 * Marketplace/account selector used by report filters.
 *
 * The selected value is a string: `all` (every account), `marketplace:{id}` (every account
 * of one marketplace) or `account:{id}` (a single store).
 */
class AccountFilter
{
    public const string ALL = 'all';

    public const string MARKETPLACE_PREFIX = 'marketplace:';

    public const string ACCOUNT_PREFIX = 'account:';

    /**
     * Options for `x-select.styled grouped`: "Todas" first, then one group per marketplace
     * with a whole-marketplace entry followed by its accounts.
     *
     * @return list<array{label: string, value: string|list<array{label: string, value: string}>}>
     */
    public static function options(bool $onlyActive = true): array
    {
        $options = [['label' => 'Todas as contas', 'value' => self::ALL]];

        $marketplaces = Marketplace::query()
            ->with(['marketplaceAccounts' => fn ($query) => $query
                ->when($onlyActive, fn (Builder $query) => $query->active())
                ->orderBy('store_name')])
            ->orderBy('name')
            ->get();

        foreach ($marketplaces as $marketplace) {
            if ($marketplace->marketplaceAccounts->isEmpty()) {
                continue;
            }

            $items = [['label' => 'Todas — '.$marketplace->name, 'value' => self::MARKETPLACE_PREFIX.$marketplace->id]];

            foreach ($marketplace->marketplaceAccounts as $account) {
                $items[] = ['label' => $account->store_name, 'value' => self::ACCOUNT_PREFIX.$account->id];
            }

            $options[] = ['label' => $marketplace->name, 'value' => $items];
        }

        return $options;
    }

    /**
     * Account ids covered by the selection; `null` means no restriction (all accounts).
     *
     * An unknown or malformed selection resolves to no account at all, never to "all".
     *
     * @return list<int>|null
     */
    public static function accountIds(?string $selection): ?array
    {
        if ($selection === null || $selection === '' || $selection === self::ALL) {
            return null;
        }

        if (str_starts_with($selection, self::ACCOUNT_PREFIX)) {
            $id = self::idFrom($selection, self::ACCOUNT_PREFIX);

            return $id === null ? [] : self::idsOf(MarketplaceAccount::query()->whereKey($id));
        }

        if (str_starts_with($selection, self::MARKETPLACE_PREFIX)) {
            $id = self::idFrom($selection, self::MARKETPLACE_PREFIX);

            return $id === null ? [] : self::idsOf(MarketplaceAccount::query()->where('marketplace_id', $id));
        }

        return [];
    }

    /**
     * Restrict a query to the selected accounts.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, ?string $selection, string $column = 'marketplace_account_id'): Builder
    {
        $accountIds = self::accountIds($selection);

        return $accountIds === null ? $query : $query->whereIn($column, $accountIds);
    }

    /**
     * Ids of the accounts matched by the query.
     *
     * @param  Builder<MarketplaceAccount>  $query
     * @return list<int>
     */
    private static function idsOf(Builder $query): array
    {
        return array_values(array_map(intval(...), $query->pluck('id')->all()));
    }

    /**
     * Extract a positive integer id after the prefix, or null when malformed.
     */
    private static function idFrom(string $selection, string $prefix): ?int
    {
        $id = substr($selection, strlen($prefix));

        return ctype_digit($id) && (int) $id > 0 ? (int) $id : null;
    }
}
