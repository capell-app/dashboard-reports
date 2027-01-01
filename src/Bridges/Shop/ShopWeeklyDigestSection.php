<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Shop;

use Capell\Admin\Support\Dashboard\DashboardSiteEvaluator;
use Capell\Core\Data\Database\SqlFragment;
use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\Shop\Enums\ShopOrderStatus;
use Capell\Shop\Models\Product;
use Capell\Shop\Models\ShopOrder;
use Capell\Shop\Models\ShopOrderLine;
use Capell\Shop\Models\ShopOrderPayment;
use Capell\Shop\Models\StoreSite;
use Capell\ShopAdmin\Actions\BuildShopReportAction;
use Capell\ShopAdmin\Data\ShopReportRequestData;
use Capell\ShopAdmin\Filament\Pages\ShopReport;
use Capell\ShopAdmin\Filament\Resources\ShopOrders\ShopOrderResource;
use Capell\ShopAdmin\Filament\Resources\ShopProducts\ShopProductResource;
use Capell\ShopAdmin\Support\Scalar;
use Capell\ShopAdmin\Support\ShopStoreAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

/**
 * Paid orders and the best-selling products for anyone who works on the
 * Shop. Revenue is shown only to those who may open Shop reports, using the
 * same check as that page and the same figures.
 */
final class ShopWeeklyDigestSection implements WeeklyDigestSection
{
    #[Override]
    public function key(): string
    {
        return 'shop';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_shop_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/shop-admin';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return false;
        }

        $gate = Gate::forUser($actor);

        return $gate->allows('viewAny', ShopOrder::class) || $gate->allows('viewAny', Product::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return [];
        }

        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        // A store can serve several sites, so figures come from each store once.
        $storeIds = $siteIds === null ? ShopStoreAccess::storeIds($actor) : $this->storesOf($siteIds);

        $rows = [
            new WeeklyDigestRowData(
                __('capell-dashboard-reports::dashboard.digest_shop_paid_orders'),
                new WeeklyDigestMetricData(
                    $this->paidOrders($storeIds, $rangeStart, $rangeEnd)->count(),
                    $this->paidOrders($storeIds, $previousStart, $rangeStart)->count(),
                ),
            ),
            ...$this->revenueRows($actor, $siteIds, $previousStart, $rangeStart, $rangeEnd),
        ];

        return [
            new WeeklyDigestTableData(
                key: 'shop-orders',
                title: __('capell-dashboard-reports::dashboard.digest_shop_orders_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: $rows,
                viewAllUrl: WeeklyDigestUrls::resource(ShopOrderResource::class),
            ),
            new WeeklyDigestTableData(
                key: 'shop-products',
                title: __('capell-dashboard-reports::dashboard.digest_shop_products_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_shop_product_column'),
                rows: $this->topProducts($storeIds, $previousStart, $rangeStart, $rangeEnd),
                viewAllUrl: WeeklyDigestUrls::resource(ShopProductResource::class),
                ranked: true,
            ),
        ];
    }

    /**
     * @param  list<int>  $siteIds
     * @return list<string>
     */
    private function storesOf(array $siteIds): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return [];
        }

        if ($siteIds === []) {
            return [];
        }

        return array_values(array_unique(array_map(
            static fn (mixed $storeId): string => Scalar::string($storeId),
            StoreSite::query()->whereIn('site_id', array_map(strval(...), $siteIds))->pluck('store_id')->all(),
        )));
    }

    /**
     * Orders by the day their money came in, as Shop reports counts them. An order placed one
     * week and paid the next would otherwise be missing from both weeks' digests.
     *
     * @param  list<string>|null  $storeIds  Null for every store.
     * @return Builder<ShopOrder>
     */
    private function paidOrders(?array $storeIds, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            throw new LogicException('Shop is not available.');
        }

        $query = ShopOrder::query();
        $table = $query->getModel()->getTable();

        if ($storeIds !== null) {
            $query->whereIn($table . '.store_id', $storeIds);
        }

        $payments = (new ShopOrderPayment)->getTable();

        return $query
            ->where($table . '.status', ShopOrderStatus::Paid->value)
            ->whereExists(
                ShopOrderPayment::query()
                    ->whereColumn($payments . '.order_id', $table . '.id')
                    ->whereColumn($payments . '.store_id', $table . '.store_id')
                    ->where($payments . '.created_at', '>=', $start)
                    ->where($payments . '.created_at', '<', $end),
            );
    }

    /**
     * Revenue by currency, from the same report Shop reports shows, for the
     * stores of the sites where the recipient may open Shop reports.
     *
     * @param  list<int>|null  $siteIds
     * @return list<WeeklyDigestRowData>
     */
    private function revenueRows(Authenticatable $actor, ?array $siteIds, CarbonImmutable $previousStart, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $reportSites = $this->reportSiteByStore($actor, $siteIds);

        if ($reportSites === []) {
            return [];
        }

        $current = $this->revenue($actor, $reportSites, $rangeStart, $rangeEnd);
        $previous = $this->revenue($actor, $reportSites, $previousStart, $rangeStart);
        $currencies = array_unique([...array_keys($current), ...array_keys($previous)]);
        sort($currencies);

        return array_map(
            static fn (string $currency): WeeklyDigestRowData => new WeeklyDigestRowData(
                __('capell-dashboard-reports::dashboard.digest_shop_revenue', ['currency' => $currency]),
                new WeeklyDigestMetricData($current[$currency] ?? 0, $previous[$currency] ?? 0),
                currency: $currency,
            ),
            $currencies,
        );
    }

    /**
     * Each store whose takings the recipient may see, with one of its sites
     * where they may open Shop reports, so the report runs in that site's
     * permission context. Shop reports decides who may see takings; this is
     * that page's own check.
     *
     * @param  list<int>|null  $siteIds
     * @return array<string, int|null> A null site is every store, checked once.
     */
    private function reportSiteByStore(Authenticatable $actor, ?array $siteIds): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return [];
        }

        if ($siteIds === null) {
            return ShopReport::canAccess() ? ['' => null] : [];
        }

        $evaluator = resolve(DashboardSiteEvaluator::class);
        $reportSiteIds = array_values(array_filter(
            $siteIds,
            static fn (int $siteId): bool => $evaluator->run($actor, $siteId, static fn (): bool => ShopReport::canAccess()),
        ));

        $sites = [];

        if ($reportSiteIds === []) {
            return $sites;
        }

        foreach (StoreSite::query()->whereIn('site_id', array_map(strval(...), $reportSiteIds))->orderBy('site_id')->get(['store_id', 'site_id']) as $link) {
            // Site ids are stored as strings on the store link.
            $sites[$link->store_id] ??= (int) Scalar::string($link->getAttribute('site_id'));
        }

        return $sites;
    }

    /**
     * @param  array<string, int|null>  $reportSites
     * @return array<string, int> Minor units by currency.
     */
    private function revenue(Authenticatable $actor, array $reportSites, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return [];
        }

        $evaluator = resolve(DashboardSiteEvaluator::class);
        $totals = [];

        foreach ($reportSites as $storeId => $siteId) {
            $request = new ShopReportRequestData($start->toDateString(), $end->subSecond()->toDateString(), storeId: $siteId === null ? null : (string) $storeId);
            $report = $siteId === null
                ? BuildShopReportAction::run($request, $actor)
                : $evaluator->run($actor, $siteId, static fn (): array => BuildShopReportAction::run($request, $actor));

            foreach ($report as $row) {
                $totals[$row->currency] = ($totals[$row->currency] ?? 0) + $row->revenueMinor;
            }
        }

        return $totals;
    }

    /**
     * Units sold on paid orders, by product name as it was on the order.
     *
     * @param  list<string>|null  $storeIds
     * @return list<WeeklyDigestRowData>
     */
    private function topProducts(?array $storeIds, CarbonImmutable $previousStart, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $current = $this->unitsByProduct($storeIds, $rangeStart, $rangeEnd, null);
        $previous = $this->unitsByProduct($storeIds, $previousStart, $rangeStart, array_keys($current));
        $rows = [];

        foreach ($current as $name => $units) {
            $rows[] = new WeeklyDigestRowData((string) $name, new WeeklyDigestMetricData($units, $previous[$name] ?? 0));
        }

        return $rows;
    }

    /**
     * @param  list<string>|null  $storeIds
     * @param  list<int|string>|null  $names  Only these products, or the top few.
     * @return array<string, int>
     */
    private function unitsByProduct(?array $storeIds, CarbonImmutable $start, CarbonImmutable $end, ?array $names): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/shop-admin') || ! CapellCore::isPackageAvailable('capell-app/shop')) {
            return [];
        }

        if ($names === []) {
            return [];
        }

        $lines = (new ShopOrderLine)->getTable();
        $orders = $this->paidOrders($storeIds, $start, $end);
        $ordersTable = $orders->getModel()->getTable();

        $base = $orders->toBase();
        $query = $base
            ->join($lines, static function ($join) use ($lines, $ordersTable): void {
                $join->on($lines . '.order_id', '=', $ordersTable . '.id')->on($lines . '.store_id', '=', $ordersTable . '.store_id');
            })
            ->select([$lines . '.product_name as digest_product'])
            ->addSelect(SqlFragment::raw(sprintf('SUM(%s) as digest_units', $base->getGrammar()->wrap($lines . '.quantity')))->expression())
            ->groupBy($lines . '.product_name')
            ->orderByDesc('digest_units')
            ->orderBy('digest_product');

        if ($names === null) {
            $query->limit(WeeklyDigestTableData::ROW_LIMIT);
        } else {
            $query->whereIn($lines . '.product_name', array_map(strval(...), $names));
        }

        $units = [];

        foreach ($query->get() as $row) {
            $units[(string) $row->digest_product] = (int) $row->digest_units;
        }

        return $units;
    }
}
