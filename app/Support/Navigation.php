<?php

namespace App\Support;

use App\Models\User;
use App\Services\Catalog\UnlinkedSkuGroups;
use Illuminate\Support\Facades\Route;

/**
 * Sidebar menu of the authenticated layout, grouped by area.
 *
 * Each item points to a named route and the permission required to see it. Items whose
 * route is not registered yet (pages built by later phases) are left out, and the layout
 * hides each remaining item with `@can` according to the user's permissions.
 */
class Navigation
{
    /**
     * Menu definition: groups in display order, each with its items.
     *
     * `active` is the route-name pattern that highlights the item (covers child pages).
     *
     * @var list<array{label: string|null, items: list<array{label: string, route: string, active: string, permission: string, icon: string}>}>
     */
    public const array MENU = [
        [
            'label' => null,
            'items' => [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard', 'permission' => 'view-dashboard', 'icon' => 'home'],
            ],
        ],
        [
            'label' => 'Operação',
            'items' => [
                ['label' => 'Importações', 'route' => 'imports.index', 'active' => 'imports.*', 'permission' => 'manage-imports', 'icon' => 'arrow-up-tray'],
                ['label' => 'Pedidos', 'route' => 'orders.index', 'active' => 'orders.*', 'permission' => 'view-orders', 'icon' => 'shopping-cart'],
                ['label' => 'SKUs não vinculados', 'route' => 'unlinked-skus.index', 'active' => 'unlinked-skus.*', 'permission' => 'link-skus', 'icon' => 'link'],
            ],
        ],
        [
            'label' => 'Análise',
            'items' => [
                ['label' => 'Rentabilidade por SKU', 'route' => 'profitability.by-sku', 'active' => 'profitability.by-sku', 'permission' => 'view-margins', 'icon' => 'chart-bar'],
                ['label' => 'Curva ABC', 'route' => 'profitability.abc', 'active' => 'profitability.abc', 'permission' => 'view-analytics', 'icon' => 'chart-pie'],
                ['label' => 'Matriz', 'route' => 'profitability.matrix', 'active' => 'profitability.matrix', 'permission' => 'view-analytics', 'icon' => 'squares-2x2'],
                ['label' => 'Evolução', 'route' => 'profitability.evolution', 'active' => 'profitability.evolution', 'permission' => 'view-analytics', 'icon' => 'arrow-trending-up'],
            ],
        ],
        [
            'label' => 'Precificação',
            'items' => [
                ['label' => 'Despesas fixas', 'route' => 'pricing.expenses.index', 'active' => 'pricing.expenses.*', 'permission' => 'manage-expenses', 'icon' => 'banknotes'],
                ['label' => 'Parâmetros', 'route' => 'pricing.parameters.index', 'active' => 'pricing.parameters.*', 'permission' => 'manage-pricing-parameters', 'icon' => 'adjustments-horizontal'],
                ['label' => 'Simulador', 'route' => 'pricing.simulator', 'active' => 'pricing.simulator', 'permission' => 'use-pricing', 'icon' => 'calculator'],
                ['label' => 'Desvio de margem', 'route' => 'pricing.deviation', 'active' => 'pricing.deviation', 'permission' => 'use-pricing', 'icon' => 'exclamation-triangle'],
            ],
        ],
        [
            'label' => 'Cadastros',
            'items' => [
                ['label' => 'Produtos', 'route' => 'catalog.products.index', 'active' => 'catalog.products.*', 'permission' => 'manage-products', 'icon' => 'cube'],
                ['label' => 'Anúncios', 'route' => 'catalog.listings.index', 'active' => 'catalog.listings.*', 'permission' => 'manage-listings', 'icon' => 'megaphone'],
                ['label' => 'Contas', 'route' => 'catalog.accounts.index', 'active' => 'catalog.accounts.*', 'permission' => 'manage-accounts', 'icon' => 'building-storefront'],
                ['label' => 'Taxas', 'route' => 'catalog.fees.index', 'active' => 'catalog.fees.*', 'permission' => 'manage-fees', 'icon' => 'receipt-percent'],
                ['label' => 'Usuários', 'route' => 'users.index', 'active' => 'users.*', 'permission' => 'manage-users', 'icon' => 'users'],
            ],
        ],
    ];

    /**
     * Home screen (route name) of each role, in priority order: the first role the user has wins.
     *
     * @var array<string, string>
     */
    public const array HOME_ROUTE_BY_ROLE = [
        'admin' => 'dashboard',
        'financeiro' => 'dashboard',
        'operacional' => 'orders.index',
    ];

    /**
     * Badge shown next to a menu item: the number of pending SKU groups on "SKUs não vinculados"
     * (null when there is nothing pending or the item has no badge).
     */
    public static function badgeFor(string $routeName): ?string
    {
        if ($routeName !== 'unlinked-skus.index') {
            return null;
        }

        $pendingGroups = app(UnlinkedSkuGroups::class)->count();

        return $pendingGroups > 0 ? (string) $pendingGroups : null;
    }

    /**
     * Route name of the post-login screen of the user's role (Admin/Financeiro → `dashboard`,
     * Operacional → `orders.index`), whether or not that page is registered yet.
     */
    public static function homeRouteForRole(User $user): ?string
    {
        foreach (self::HOME_ROUTE_BY_ROLE as $role => $routeName) {
            if ($user->hasRole($role)) {
                return $routeName;
            }
        }

        return null;
    }

    /**
     * Groups whose items have a registered route; groups left without items are dropped.
     *
     * @return list<array{label: string|null, items: list<array{label: string, route: string, active: string, permission: string, icon: string}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::MENU as $group) {
            $items = array_values(array_filter(
                $group['items'],
                fn (array $item): bool => Route::has($item['route']),
            ));

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * Route name of the user's home screen: the first menu item the user may access.
     *
     * Follows the menu order, so Admin/Financeiro land on `dashboard` and Operacional
     * (without `view-dashboard`) on `orders.index`. Null when no accessible page exists yet.
     */
    public static function homeRouteFor(User $user): ?string
    {
        foreach (self::groups() as $group) {
            foreach ($group['items'] as $item) {
                if ($user->can($item['permission'])) {
                    return $item['route'];
                }
            }
        }

        return null;
    }

    /**
     * Whether the user may see at least one item of the group (decides if its heading is shown).
     *
     * @param  array{label: string|null, items: list<array{label: string, route: string, active: string, permission: string, icon: string}>}  $group
     */
    public static function hasVisibleItems(array $group, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        foreach ($group['items'] as $item) {
            if ($user->can($item['permission'])) {
                return true;
            }
        }

        return false;
    }
}
