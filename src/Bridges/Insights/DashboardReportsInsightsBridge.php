<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\Insights;

use Capell\Admin\Support\Dashboard\DashboardSiteEvaluator;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestDayData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestInsightsData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestSourceData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTrendingUrlData;
use Capell\Insights\Actions\BuildAcquisitionSourcesQueryAction;
use Capell\Insights\Actions\BuildDeviceBreakdownQueryAction;
use Capell\Insights\Actions\BuildInsightsOverviewStatsAction;
use Capell\Insights\Actions\BuildPopularPagesQueryAction;
use Capell\Insights\Actions\BuildTopCountriesQueryAction;
use Capell\Insights\Data\InsightsWindowData;
use Capell\Insights\Filament\Pages\InsightsPage;
use Capell\Insights\Support\InsightsCountryName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * The only place Dashboard Reports reads Insights. It returns nothing unless
 * Insights is installed, the recipient may open Insights on at least one of
 * their sites and Insights recorded something, so the digest leaves its
 * panels out.
 */
final class DashboardReportsInsightsBridge
{
    public const int TRENDING_URL_LIMIT = 5;

    public const int GROWING_URL_LIMIT = 3;

    public const int SOURCE_LIMIT = 5;

    public const int COUNTRY_LIMIT = 5;

    /** The visits-by-day chart covers a week; a longer range gets no chart. */
    public const int CHART_DAY_LIMIT = 7;

    /** Insights' device classes: desktop, mobile and tablet. */
    public const int DEVICE_LIMIT = 3;

    /**
     * Every Insights panel of one recipient's digest, or null when there is
     * nothing to show them.
     *
     * @param  list<int>|null  $siteIds  Null for a recipient who can see every site.
     */
    public static function digest(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): ?WeeklyDigestInsightsData
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return null;
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return null;
        }

        $sites = self::insightsSiteIds($actor, $siteIds);

        if ($sites === []) {
            return null;
        }

        $visits = self::overviewMetric('unique-visits', $sites, $rangeStart, $rangeEnd);
        $pageViews = self::overviewMetric('page-views', $sites, $rangeStart, $rangeEnd);
        [$trending, $growing] = self::pages($actor, $siteIds, $rangeStart, $rangeEnd);
        $sources = self::sources($sites, $rangeStart, $rangeEnd);
        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        $countries = self::shares(self::countryTotals($sites, $rangeStart, $rangeEnd), self::countryTotals($sites, $previousStart, $rangeStart), self::COUNTRY_LIMIT);
        $devices = self::shares(self::deviceTotals($sites, $rangeStart, $rangeEnd), self::deviceTotals($sites, $previousStart, $rangeStart), self::DEVICE_LIMIT);

        if ($visits->isEmpty() && $pageViews->isEmpty() && $trending === [] && $sources === [] && $countries === [] && $devices === []) {
            return null;
        }

        return new WeeklyDigestInsightsData(
            visits: $visits,
            pageViews: $pageViews,
            days: $visits->isEmpty() ? [] : self::visitsByDay($sites, $rangeStart, $rangeEnd),
            trendingUrls: $trending,
            growingUrls: $growing,
            sources: $sources,
            countries: $countries,
            devices: $devices,
            reportUrl: self::reportUrl(),
        );
    }

    /** The Insights report, for the digest's "View all" link. */
    public static function reportUrl(): ?string
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return null;
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return null;
        }

        try {
            return InsightsPage::getUrl();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The recipient's sites they may open Insights on. A recipient who sees
     * every site is read across all of them at once, as null.
     *
     * @param  list<int>|null  $siteIds
     * @return list<int|null>
     */
    private static function insightsSiteIds(Authenticatable $actor, ?array $siteIds): array
    {
        return array_values(array_filter($siteIds ?? [null], static fn (?int $siteId): bool => self::mayOpenInsights($actor, $siteId)));
    }

    /**
     * One figure from the Insights overview, in the range against the range
     * of the same length just before it. Insights counts a visitor once for
     * each day they visited.
     *
     * @param  list<int|null>  $sites
     */
    private static function overviewMetric(string $statId, array $sites, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): WeeklyDigestMetricData
    {
        $length = (int) $rangeStart->diffInSeconds($rangeEnd);

        return new WeeklyDigestMetricData(
            self::overviewTotal($statId, $sites, $rangeStart, $rangeEnd),
            self::overviewTotal($statId, $sites, $rangeStart->subSeconds($length), $rangeStart),
        );
    }

    /**
     * @param  list<int|null>  $sites
     */
    private static function overviewTotal(string $statId, array $sites, CarbonImmutable $start, CarbonImmutable $end): int
    {
        // Every caller checks this first; repeated so each Insights read sits behind its own guard.
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return 0;
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return 0;
        }

        $total = 0;

        foreach ($sites as $siteId) {
            $stat = BuildInsightsOverviewStatsAction::run(new InsightsWindowData($start, $end->subSecond(), $siteId))->firstWhere('id', $statId);
            $total += is_array($stat) ? (int) $stat['value'] : 0;
        }

        return $total;
    }

    /**
     * Visits on each day of the range against the same day of the range
     * before, read from the same Insights overview as the weekly figure.
     *
     * @param  list<int|null>  $sites
     * @return list<WeeklyDigestDayData>
     */
    private static function visitsByDay(array $sites, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        // Calendar days, not 24-hour blocks: a week that crosses a clock change is 167 or 169 hours long and still seven days.
        $dayStarts = [];

        for ($dayStart = $rangeStart; $dayStart->lessThan($rangeEnd); $dayStart = $dayStart->addDay()) {
            if (count($dayStarts) === self::CHART_DAY_LIMIT) {
                return [];
            }

            $dayStarts[] = $dayStart;
        }

        $dayCount = count($dayStarts);
        $days = [];

        foreach ($dayStarts as $dayStart) {
            $dayEnd = $dayStart->addDay()->min($rangeEnd);

            $days[] = new WeeklyDigestDayData($dayStart, new WeeklyDigestMetricData(
                self::overviewTotal('unique-visits', $sites, $dayStart, $dayEnd),
                self::overviewTotal('unique-visits', $sites, $dayStart->subDays($dayCount), $dayEnd->subDays($dayCount)),
            ));
        }

        return $days;
    }

    /**
     * The most viewed URLs, and the URLs whose views grew most on the range
     * before, each with its page views in both ranges.
     *
     * Only the path is shown: Insights takes the rest of a recorded URL from
     * the visitor's browser, so its host cannot be trusted in an email.
     *
     * @param  list<int>|null  $siteIds
     * @return array{list<WeeklyDigestTrendingUrlData>, list<WeeklyDigestTrendingUrlData>}
     */
    private static function pages(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return [[], []];
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return [[], []];
        }

        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        /** @var list<array{site: int|null, path: string, current: int, previous: int}> $candidates */
        $candidates = [];

        foreach (self::trendingSiteIds($siteIds) as $siteId) {
            if (! self::mayOpenInsights($actor, $siteId)) {
                continue;
            }

            $current = BuildPopularPagesQueryAction::run(new InsightsWindowData($rangeStart, $rangeEnd->subSecond(), $siteId));

            if ($current->isEmpty()) {
                continue;
            }

            $previous = [];

            foreach (BuildPopularPagesQueryAction::run(new InsightsWindowData($previousStart, $rangeStart->subSecond(), $siteId)) as $row) {
                $previous[$row['path']] = $row['page_views'];
            }

            foreach ($current as $row) {
                $candidates[] = [
                    'site' => $siteId,
                    'path' => $row['path'],
                    'current' => $row['page_views'],
                    'previous' => $previous[$row['path']] ?? 0,
                ];
            }
        }

        usort($candidates, static fn (array $left, array $right): int => [$right['current'], $left['path'], $left['site']] <=> [$left['current'], $right['path'], $right['site']]);
        $trending = array_slice($candidates, 0, self::TRENDING_URL_LIMIT);

        // A page already in Most viewed is not repeated under Growing fastest.
        $trendingKeys = array_map(static fn (array $candidate): string => $candidate['site'] . '|' . $candidate['path'], $trending);
        $growing = array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => $candidate['current'] > $candidate['previous'] && ! in_array($candidate['site'] . '|' . $candidate['path'], $trendingKeys, true),
        ));
        usort($growing, static fn (array $left, array $right): int => [$right['current'] - $right['previous'], $right['current'], $left['path'], $left['site']] <=> [$left['current'] - $left['previous'], $left['current'], $right['path'], $right['site']]);
        $growing = array_slice($growing, 0, self::GROWING_URL_LIMIT);

        $titles = self::pageTitles([...$trending, ...$growing]);

        return [self::urlData($trending, $titles), self::urlData($growing, $titles)];
    }

    /**
     * @param  list<array{site: int|null, path: string, current: int, previous: int}>  $candidates
     * @param  array<int, array<string, string>>  $titles
     * @return list<WeeklyDigestTrendingUrlData>
     */
    private static function urlData(array $candidates, array $titles): array
    {
        $siteNames = self::siteNamesWhenMixed($candidates);

        return array_map(
            static fn (array $candidate): WeeklyDigestTrendingUrlData => new WeeklyDigestTrendingUrlData(
                $candidate['path'],
                new WeeklyDigestMetricData($candidate['current'], $candidate['previous']),
                $candidate['site'] === null ? null : ($siteNames[$candidate['site']] ?? null),
                $titles[$candidate['site'] ?? 0][$candidate['path']] ?? null,
            ),
            $candidates,
        );
    }

    /**
     * Visits by where they came from, grouped under readable names, busiest
     * first, with each source's share of this week's visits.
     *
     * @param  list<int|null>  $sites
     * @return list<WeeklyDigestSourceData>
     */
    private static function sources(array $sites, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));

        return self::shares(self::sourceTotals($sites, $rangeStart, $rangeEnd), self::sourceTotals($sites, $previousStart, $rangeStart), self::SOURCE_LIMIT);
    }

    /**
     * The largest groups by visits this week, most first and then by name, each
     * with last week's visits and its share of this week's total.
     *
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return list<WeeklyDigestSourceData>
     */
    private static function shares(array $current, array $previous, int $limit): array
    {
        $total = array_sum($current);

        if ($total <= 0) {
            return [];
        }

        // A numeric label such as a campaign called "2026" comes back as an int key.
        $labels = array_map(static fn (int|string $label): string => (string) $label, array_keys($current));
        usort($labels, static fn (string $left, string $right): int => [$current[$right], $left] <=> [$current[$left], $right]);

        return array_map(
            static fn (string $label): WeeklyDigestSourceData => new WeeklyDigestSourceData(
                $label,
                new WeeklyDigestMetricData($current[$label], $previous[$label] ?? 0),
                (int) round($current[$label] * 100 / $total),
            ),
            array_slice($labels, 0, $limit),
        );
    }

    /**
     * Visits with a known country, by the country's name in the application's
     * language. Insights stores only a two-letter code, and anything else is
     * left out, so no text a visitor sent reaches the email.
     *
     * @param  list<int|null>  $sites
     * @return array<string, int>
     */
    private static function countryTotals(array $sites, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return [];
        }

        $totals = [];

        foreach ($sites as $siteId) {
            foreach (BuildTopCountriesQueryAction::run(new InsightsWindowData($start, $end->subSecond(), $siteId), null) as $row) {
                $code = strtoupper($row['country_code']);

                if ($row['visits'] <= 0 || preg_match('/^[A-Z]{2}$/', $code) !== 1) {
                    continue;
                }

                $name = InsightsCountryName::for($code);
                $totals[$name] = ($totals[$name] ?? 0) + $row['visits'];
            }
        }

        return $totals;
    }

    /**
     * Visits with a known device class, by the class's name.
     *
     * @param  list<int|null>  $sites
     * @return array<string, int>
     */
    private static function deviceTotals(array $sites, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return [];
        }

        $totals = [];

        foreach ($sites as $siteId) {
            foreach (BuildDeviceBreakdownQueryAction::run(new InsightsWindowData($start, $end->subSecond(), $siteId)) as $row) {
                $label = self::deviceLabel($row['device_type']);

                if ($row['visits'] <= 0 || $label === null) {
                    continue;
                }

                $totals[$label] = ($totals[$label] ?? 0) + $row['visits'];
            }
        }

        return $totals;
    }

    /** The digest's own name for an Insights device class; any other value is left out. */
    private static function deviceLabel(string $deviceType): ?string
    {
        return match ($deviceType) {
            'desktop' => (string) __('capell-dashboard-reports::dashboard.digest_device_desktop'),
            'mobile' => (string) __('capell-dashboard-reports::dashboard.digest_device_mobile'),
            'tablet' => (string) __('capell-dashboard-reports::dashboard.digest_device_tablet'),
            default => null,
        };
    }

    /**
     * @param  list<int|null>  $sites
     * @return array<string, int>
     */
    private static function sourceTotals(array $sites, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/insights')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/insights')) {
            return [];
        }

        $totals = [];

        foreach ($sites as $siteId) {
            foreach (BuildAcquisitionSourcesQueryAction::run(new InsightsWindowData($start, $end->subSecond(), $siteId), null) as $row) {
                if ($row['visits'] <= 0) {
                    continue;
                }

                $label = WeeklyDigestSourceLabel::for($row);
                $totals[$label] = ($totals[$label] ?? 0) + $row['visits'];
            }
        }

        return $totals;
    }

    /**
     * The name of the page each trending path belongs to, read from Capell's
     * own page addresses, keyed by site and then path. Site 0 holds the first
     * match on any site, used only for a list that is not split by site, so a
     * recipient limited to some sites never sees another site's page names.
     *
     * @param  list<array{site: int|null, path: string, current: int, previous: int}>  $trending
     * @return array<int, array<string, string>>
     */
    private static function pageTitles(array $trending): array
    {
        if ($trending === []) {
            return [];
        }

        $titles = [];

        $urls = PageUrl::query()
            ->whereIn('url', array_values(array_unique(array_column($trending, 'path'))))
            ->where('pageable_type', (new Page)->getMorphClass())
            ->whereNull('target_url')
            ->with('pageable')
            ->orderBy('id')
            ->get();

        foreach ($urls as $url) {
            $name = $url->pageable instanceof Page ? $url->pageable->name : null;

            if (! is_string($name) || $name === '') {
                continue;
            }

            $titles[(int) $url->site_id][(string) $url->url] ??= $name;
            $titles[0][(string) $url->url] ??= $name;
        }

        return $titles;
    }

    /**
     * A recipient who sees every site still gets each site counted on its own,
     * so the same path on two sites is never added together.
     *
     * @param  list<int>|null  $siteIds
     * @return list<int|null>
     */
    private static function trendingSiteIds(?array $siteIds): array
    {
        if ($siteIds !== null) {
            return $siteIds;
        }

        $allSiteIds = Site::query()->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all();

        return count($allSiteIds) > 1 ? array_values($allSiteIds) : [null];
    }

    /**
     * @param  list<array{site: int|null, path: string, current: int, previous: int}>  $trending
     * @return array<int, string>
     */
    private static function siteNamesWhenMixed(array $trending): array
    {
        $siteIds = array_values(array_unique(array_filter(array_column($trending, 'site'), static fn (?int $siteId): bool => $siteId !== null)));

        if (count($siteIds) < 2) {
            return [];
        }

        $names = [];

        foreach (Site::query()->whereKey($siteIds)->get(['id', 'name']) as $site) {
            $names[$site->id] = (string) $site->name;
        }

        return $names;
    }

    private static function mayOpenInsights(Authenticatable $actor, ?int $siteId): bool
    {
        $mayOpen = static fn (): bool => $actor instanceof Authorizable && $actor->can('View:InsightsPage');

        return $siteId === null ? $mayOpen() : resolve(DashboardSiteEvaluator::class)->allows($actor, $siteId, $mayOpen);
    }
}
