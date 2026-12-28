<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\UrlManager;

use Capell\Admin\Support\Dashboard\DashboardSiteEvaluator;
use Capell\Admin\Support\Permissions\CapellAbility;
use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\UrlManager\Enums\NotFoundOpportunityStatus;
use Capell\UrlManager\Enums\UrlManagerPermission;
use Capell\UrlManager\Filament\Pages\NotFoundOpportunitiesPage;
use Capell\UrlManager\Models\NotFoundOpportunity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Override;
use Throwable;

/**
 * Addresses that first answered "not found" this week and are still open,
 * with how often visitors hit each, each linking to the form that turns it
 * into a redirect. Fewer is better.
 */
final class UrlManagerWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'url-manager-not-found';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_not_found_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/url-manager';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            return false;
        }

        if (! CapellCore::isPackageInstalled('capell-app/url-manager')) {
            return false;
        }

        if (! $actor instanceof Authorizable) {
            return false;
        }

        return CapellAbility::allowsFor($actor, UrlManagerPermission::ViewNotFoundOpportunitiesPage->value)
            || CapellAbility::allowsFor($actor, UrlManagerPermission::ManageNotFoundOpportunities->value);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            return [];
        }

        if (! CapellCore::isPackageInstalled('capell-app/url-manager')) {
            return [];
        }

        $url = $this->notFoundUrl();

        return [
            new WeeklyDigestTableData(
                key: 'url-manager-not-found',
                title: __('capell-dashboard-reports::dashboard.digest_not_found_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    // Every address visitors hit that was first seen in each week, whether or not it has been handled since, so the weeks compare fairly.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_not_found_new'),
                        fn (): Builder => $this->opportunities($siteIds, openOnly: false),
                        'first_seen_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: $url,
            ),
            new WeeklyDigestTableData(
                key: 'url-manager-not-found-urls',
                title: __('capell-dashboard-reports::dashboard.digest_not_found_urls_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_page'),
                rows: $this->newAddresses($siteIds, $this->sitesManaging($actor, $siteIds), $rangeStart, $rangeEnd),
                viewAllUrl: $url,
                ranked: true,
            ),
        ];
    }

    /**
     * Addresses visitors hit on the given sites, still open unless asked
     * otherwise; install-wide ones (with no site) only when the recipient
     * works on every site. Addresses imported from SEO Suite's crawl have no
     * hits and are left out.
     *
     * @param  list<int>|null  $siteIds
     * @return Builder<NotFoundOpportunity>
     */
    private function opportunities(?array $siteIds, bool $openOnly = true): Builder
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            throw new LogicException('URL Manager is not available.');
        }

        $query = NotFoundOpportunity::query()->where('hit_count', '>', 0);

        if ($openOnly) {
            $query->where('status', NotFoundOpportunityStatus::Open->value);
        }

        if ($siteIds !== null) {
            $query->whereIn('site_id', $siteIds);
        }

        return $query;
    }

    /**
     * The addresses first seen this week with the most hits. Each one is new,
     * so its hits so far stand against none the week before. An address links
     * to the form that turns it into a redirect only on a site where the
     * recipient may do that.
     *
     * @param  list<int>|null  $siteIds
     * @param  list<int>|null  $managedSiteIds  Null for every site.
     * @return list<WeeklyDigestRowData>
     */
    private function newAddresses(?array $siteIds, ?array $managedSiteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            return [];
        }

        $rows = [];

        foreach ($this->between($this->opportunities($siteIds), 'first_seen_at', null, $rangeStart, $rangeEnd)
            ->orderByDesc('hit_count')
            ->orderBy('source_url')
            ->limit(WeeklyDigestTableData::ROW_LIMIT)
            ->get(['id', 'site_id', 'source_url', 'hit_count']) as $opportunity) {
            $manages = $managedSiteIds === null || in_array($opportunity->site_id, $managedSiteIds, true);
            $rows[] = new WeeklyDigestRowData(
                $opportunity->source_url,
                new WeeklyDigestMetricData($opportunity->hit_count, 0),
                WeeklyDigestDirection::LowerIsBetter,
                url: $manages ? $this->notFoundUrl(['tableAction' => 'convert_to_redirect', 'tableActionRecord' => $opportunity->getKey()]) : null,
            );
        }

        return $rows;
    }

    /**
     * The recipient's sites where they may turn a not-found address into a
     * redirect: null for every site, as the digest's own site check does when
     * it gives the section every site. A site role holds on one site at a
     * time, so each site is checked inside its own permission context.
     *
     * @param  list<int>|null  $siteIds
     * @return list<int>|null
     */
    private function sitesManaging(Authenticatable $actor, ?array $siteIds): ?array
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            return [];
        }

        if (! $actor instanceof Authorizable) {
            return [];
        }

        $manages = static fn (): bool => CapellAbility::allowsFor($actor, UrlManagerPermission::ManageNotFoundOpportunities->value);

        if ($siteIds === null) {
            return $manages() ? null : [];
        }

        $evaluator = resolve(DashboardSiteEvaluator::class);

        return array_values(array_filter($siteIds, static fn (int $siteId): bool => $evaluator->allows($actor, $siteId, $manages)));
    }

    /**
     * The not-found list, or with a table action the form that turns one address into a redirect.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function notFoundUrl(array $parameters = []): ?string
    {
        if (! CapellCore::isPackageAvailable('capell-app/url-manager')) {
            return null;
        }

        try {
            return NotFoundOpportunitiesPage::getUrl($parameters);
        } catch (Throwable) {
            return null;
        }
    }
}
