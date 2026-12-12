<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\SeoSuite;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\SeoSuite\Filament\Pages\SearchRankingsPage;
use Capell\SeoSuite\Models\SearchConsoleQueryMetric;
use Capell\SeoSuite\Models\SearchConsoleUrlMetric;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;
use Throwable;

/**
 * Google Search clicks and impressions, the top and fastest-growing search
 * queries and the pages losing clicks, from SEO Suite's Search Console sync.
 *
 * SEO Suite syncs Search Console in 28-day windows, each against the 28 days
 * before, so the section shows each site's latest window and names its
 * dates; a site whose latest window ended more than two weeks before the
 * digest week ends has stopped syncing and is left out.
 */
final class SeoSuiteWeeklyDigestSection implements WeeklyDigestSection
{
    /** A window that ended longer ago than this before the digest week ends is stale. */
    public const int FRESH_DAYS = 14;

    /** The query list is read in full so it can be totalled across a query's pages; this caps it. */
    private const int QUERY_READ_LIMIT = 2000;

    #[Override]
    public function key(): string
    {
        return 'seo-suite-search';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_search_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/seo-suite';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/seo-suite')) {
            return false;
        }

        if (! CapellCore::isPackageInstalled('capell-app/seo-suite')) {
            return false;
        }

        return $actor instanceof Authorizable && $actor->can('View:SearchRankingsPage');
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/seo-suite')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/seo-suite')) {
            return [];
        }

        $pageWindows = $this->latestWindows(SearchConsoleUrlMetric::query(), $siteIds, $rangeEnd);

        if ($pageWindows === []) {
            return [];
        }

        $url = $this->rankingsUrl();
        $totals = $this->inWindows(SearchConsoleUrlMetric::query(), $pageWindows)
            ->toBase()
            ->selectRaw('COALESCE(SUM(clicks), 0) as clicks, COALESCE(SUM(previous_clicks), 0) as previous_clicks')
            ->selectRaw('COALESCE(SUM(impressions), 0) as impressions, COALESCE(SUM(previous_impressions), 0) as previous_impressions')
            ->first();
        [$topQueries, $risingQueries] = $this->queries($siteIds, $rangeEnd);

        return [
            new WeeklyDigestTableData(
                key: 'seo-suite-search',
                title: $this->title($pageWindows),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_search_clicks'), new WeeklyDigestMetricData($this->integer($totals?->clicks), $this->integer($totals?->previous_clicks))),
                    new WeeklyDigestRowData(__('capell-dashboard-reports::dashboard.digest_search_impressions'), new WeeklyDigestMetricData($this->integer($totals?->impressions), $this->integer($totals?->previous_impressions))),
                ],
                viewAllUrl: $url,
            ),
            new WeeklyDigestTableData(
                key: 'seo-suite-search-queries',
                title: __('capell-dashboard-reports::dashboard.digest_search_queries_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_search_query_column'),
                rows: $topQueries,
                viewAllUrl: $url,
                ranked: true,
            ),
            new WeeklyDigestTableData(
                key: 'seo-suite-search-rising',
                title: __('capell-dashboard-reports::dashboard.digest_search_rising_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_search_query_column'),
                rows: $risingQueries,
                ranked: true,
            ),
            new WeeklyDigestTableData(
                key: 'seo-suite-search-declining',
                title: __('capell-dashboard-reports::dashboard.digest_search_declining_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_page'),
                rows: $this->decliningPages($pageWindows),
                ranked: true,
            ),
        ];
    }

    /**
     * Each site's latest synced window, left out when it is stale.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>|null  $siteIds
     * @return list<array{site: int, start: string, end: string}>
     */
    private function latestWindows(Builder $query, ?array $siteIds, CarbonImmutable $rangeEnd): array
    {
        $freshFrom = $rangeEnd->subDays(self::FRESH_DAYS)->toDateString();
        $latest = (clone $query)
            ->toBase()
            ->when($siteIds !== null, static fn ($builder) => $builder->whereIn('site_id', $siteIds ?? []))
            ->select('site_id')
            ->selectRaw('MAX(window_end) as latest_end')
            ->groupBy('site_id')
            ->get();
        $windows = [];

        foreach ($latest as $row) {
            $end = substr((string) $row->latest_end, 0, 10);

            if ($end < $freshFrom) {
                continue;
            }

            $start = (clone $query)->where('site_id', (int) $row->site_id)->whereDate('window_end', $end)->max('window_start');

            if (is_string($start)) {
                $windows[] = ['site' => (int) $row->site_id, 'start' => substr($start, 0, 10), 'end' => $end];
            }
        }

        return $windows;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<array{site: int, start: string, end: string}>  $windows
     * @return Builder<TModel>
     */
    private function inWindows(Builder $query, array $windows): Builder
    {
        return $query->where(static function (Builder $any) use ($windows): void {
            foreach ($windows as $window) {
                $any->orWhere(static fn (Builder $one): Builder => $one
                    ->where('site_id', $window['site'])
                    ->whereDate('window_start', $window['start'])
                    ->whereDate('window_end', $window['end']));
            }
        });
    }

    /**
     * The queries with the most clicks, and the fastest-growing queries not
     * already among them, each totalled across the pages it reached.
     *
     * @param  list<int>|null  $siteIds
     * @return array{0: list<WeeklyDigestRowData>, 1: list<WeeklyDigestRowData>}
     */
    private function queries(?array $siteIds, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/seo-suite')) {
            return [[], []];
        }

        if (! CapellCore::isPackageInstalled('capell-app/seo-suite')) {
            return [[], []];
        }

        $windows = $this->latestWindows(SearchConsoleQueryMetric::query(), $siteIds, $rangeEnd);

        if ($windows === []) {
            return [[], []];
        }

        $totals = [];

        foreach ($this->inWindows(SearchConsoleQueryMetric::query(), $windows)
            ->toBase()
            ->selectRaw('query_hash, MIN(query) as query_text, SUM(clicks) as total_clicks, SUM(previous_clicks) as total_previous_clicks')
            ->groupBy('query_hash')
            ->orderByDesc('total_clicks')
            ->limit(self::QUERY_READ_LIMIT)
            ->get() as $row) {
            $query = trim((string) $row->query_text);

            if ($query !== '') {
                $totals[$query] = new WeeklyDigestMetricData(
                    ($totals[$query]->current ?? 0) + $this->integer($row->total_clicks),
                    ($totals[$query]->previous ?? 0) + $this->integer($row->total_previous_clicks),
                );
            }
        }

        $top = array_filter($totals, static fn (WeeklyDigestMetricData $metric): bool => $metric->current > 0);
        uksort($top, static fn (string $left, string $right): int => [$top[$right]->current, $left] <=> [$top[$left]->current, $right]);
        $top = array_slice($top, 0, WeeklyDigestTableData::ROW_LIMIT, true);

        $rising = array_filter($totals, static fn (WeeklyDigestMetricData $metric): bool => $metric->change() > 0);
        $rising = array_diff_key($rising, $top);
        uksort($rising, static fn (string $left, string $right): int => [$rising[$right]->change(), $rising[$right]->current, $left] <=> [$rising[$left]->change(), $rising[$left]->current, $right]);

        return [$this->rows($top), $this->rows(array_slice($rising, 0, WeeklyDigestTableData::ROW_LIMIT, true))];
    }

    /**
     * @param  list<array{site: int, start: string, end: string}>  $windows
     * @return list<WeeklyDigestRowData>
     */
    private function decliningPages(array $windows): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/seo-suite')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/seo-suite')) {
            return [];
        }

        $rows = [];

        foreach ($this->inWindows(SearchConsoleUrlMetric::query(), $windows)
            ->toBase()
            ->where('click_delta', '<', 0)
            ->orderBy('click_delta')
            ->orderBy('url')
            ->limit(WeeklyDigestTableData::ROW_LIMIT)
            ->get(['url', 'clicks', 'previous_clicks']) as $row) {
            // Search Console reports full addresses on the site's own host; the path is what an editor recognises.
            $path = parse_url((string) $row->url, PHP_URL_PATH);
            $rows[] = new WeeklyDigestRowData(is_string($path) && $path !== '' ? $path : '/', new WeeklyDigestMetricData($this->integer($row->clicks), $this->integer($row->previous_clicks)));
        }

        return $rows;
    }

    /**
     * @param  array<string, WeeklyDigestMetricData>  $metrics
     * @return list<WeeklyDigestRowData>
     */
    private function rows(array $metrics): array
    {
        $rows = [];

        foreach ($metrics as $label => $metric) {
            $rows[] = new WeeklyDigestRowData((string) $label, $metric);
        }

        return $rows;
    }

    /**
     * @param  non-empty-list<array{site: int, start: string, end: string}>  $windows
     */
    private function title(array $windows): string
    {
        $start = CarbonImmutable::parse(min(array_column($windows, 'start')));
        $end = CarbonImmutable::parse(max(array_column($windows, 'end')));

        return __('capell-dashboard-reports::dashboard.digest_search_title', [
            'from' => $start->toFormattedDateString(),
            'to' => $end->toFormattedDateString(),
            'days' => (int) $start->diffInDays($end) + 1,
        ]);
    }

    private function rankingsUrl(): ?string
    {
        if (! CapellCore::isPackageAvailable('capell-app/seo-suite')) {
            return null;
        }

        try {
            return SearchRankingsPage::getUrl();
        } catch (Throwable) {
            return null;
        }
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
