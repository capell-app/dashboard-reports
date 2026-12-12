<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Everything the digest reads from Insights for one recipient: visits and
 * page views, visits by day, the pages growing fastest and most viewed, and
 * where visits came from, by source, country and device. Built only for the sites the recipient may open
 * Insights on.
 */
final class WeeklyDigestInsightsData extends Data
{
    /**
     * @param  list<WeeklyDigestDayData>  $days
     * @param  list<WeeklyDigestTrendingUrlData>  $trendingUrls
     * @param  list<WeeklyDigestTrendingUrlData>  $growingUrls
     * @param  list<WeeklyDigestSourceData>  $sources
     * @param  list<WeeklyDigestSourceData>  $countries
     * @param  list<WeeklyDigestSourceData>  $devices
     */
    public function __construct(
        public readonly WeeklyDigestMetricData $visits,
        public readonly WeeklyDigestMetricData $pageViews,
        public readonly array $days = [],
        public readonly array $trendingUrls = [],
        public readonly array $growingUrls = [],
        public readonly array $sources = [],
        public readonly array $countries = [],
        public readonly array $devices = [],
        public readonly ?string $reportUrl = null,
    ) {}

    /** The day with the most visits this week, the earliest on a tie, or null when no day had any. */
    public function busiestDay(): ?CarbonImmutable
    {
        $busiest = null;

        foreach ($this->days as $day) {
            if ($day->visits->current > 0 && ($busiest === null || $day->visits->current > $busiest->visits->current)) {
                $busiest = $day;
            }
        }

        return $busiest?->day;
    }

    /** The highest daily figure in either week, which sets the scale of the chart. */
    public function busiestDayVisits(): int
    {
        $highest = 0;

        foreach ($this->days as $day) {
            $highest = max($highest, $day->visits->current, $day->visits->previous);
        }

        return $highest;
    }

    /**
     * Page title with its path beneath, or the path alone when no page owns
     * it. The site is named only when the list mixes sites.
     */
    public function trendingTable(): WeeklyDigestTableData
    {
        return $this->pageTable('trending', __('capell-dashboard-reports::dashboard.digest_content_most_viewed'), $this->trendingUrls, $this->reportUrl);
    }

    public function growingTable(): WeeklyDigestTableData
    {
        return $this->pageTable('growing', __('capell-dashboard-reports::dashboard.digest_content_growing'), $this->growingUrls);
    }

    /**
     * @param  list<WeeklyDigestTrendingUrlData>  $urls
     */
    private function pageTable(string $key, string $title, array $urls, ?string $viewAllUrl = null): WeeklyDigestTableData
    {
        return new WeeklyDigestTableData(
            key: $key,
            title: $title,
            labelHeading: __('capell-dashboard-reports::dashboard.digest_column_page'),
            rows: array_map(static function (WeeklyDigestTrendingUrlData $trending): WeeklyDigestRowData {
                $where = $trending->site === null
                    ? $trending->path
                    : __('capell-dashboard-reports::dashboard.digest_trending_path_on_site', ['path' => $trending->path, 'site' => $trending->site]);

                return $trending->title === null
                    ? new WeeklyDigestRowData($where, $trending->views)
                    : new WeeklyDigestRowData($trending->title, $trending->views, detail: $where);
            }, $urls),
            viewAllUrl: $viewAllUrl,
        );
    }
}
