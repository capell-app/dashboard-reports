<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\SiteMonitor;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Bridges\CountsWeeklyDigestRows;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestMetricData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestRowData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestUrls;
use Capell\SiteMonitor\Enums\SiteMonitorIncidentStatus;
use Capell\SiteMonitor\Filament\Resources\SiteMonitorIncidents\SiteMonitorIncidentResource;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Models\SiteMonitorTarget;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Override;

/**
 * Incidents opened, those still open and the monitors that failed most, for
 * people who watch the site monitor. Fewer incidents is better.
 */
final class SiteMonitorWeeklyDigestSection implements WeeklyDigestSection
{
    use CountsWeeklyDigestRows;

    #[Override]
    public function key(): string
    {
        return 'site-monitor';
    }

    #[Override]
    public function label(): string
    {
        return __('capell-dashboard-reports::dashboard.digest_site_monitor_label');
    }

    #[Override]
    public function package(): string
    {
        return 'capell-app/site-monitor';
    }

    #[Override]
    public function enabledByDefault(): bool
    {
        return true;
    }

    #[Override]
    public function allows(Authenticatable $actor): bool
    {
        if (! CapellCore::isPackageAvailable('capell-app/site-monitor')) {
            return false;
        }

        return Gate::forUser($actor)->allows('viewAny', SiteMonitorIncident::class);
    }

    #[Override]
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/site-monitor')) {
            return [];
        }

        $url = WeeklyDigestUrls::resource(SiteMonitorIncidentResource::class);

        // Incidents carry no site of their own, so the site filter goes through the monitor and the rows count every site.
        return [
            new WeeklyDigestTableData(
                key: 'site-monitor',
                title: __('capell-dashboard-reports::dashboard.digest_site_monitor_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_column_metric_generic'),
                rows: [
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_site_monitor_incidents'),
                        fn (): Builder => $this->incidents($siteIds),
                        'opened_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                    // Incidents opened in each week that have not recovered yet.
                    $this->countRow(
                        __('capell-dashboard-reports::dashboard.digest_site_monitor_open'),
                        fn (): Builder => $this->incidents($siteIds)->where('status', SiteMonitorIncidentStatus::Open->value),
                        'opened_at',
                        null,
                        $rangeStart,
                        $rangeEnd,
                        WeeklyDigestDirection::LowerIsBetter,
                    ),
                ],
                viewAllUrl: $url,
            ),
            new WeeklyDigestTableData(
                key: 'site-monitor-targets',
                title: __('capell-dashboard-reports::dashboard.digest_site_monitor_targets_title'),
                labelHeading: __('capell-dashboard-reports::dashboard.digest_site_monitor_target_column'),
                rows: $this->incidentsPerMonitor($siteIds, $rangeStart, $rangeEnd),
                viewAllUrl: $url,
                ranked: true,
            ),
        ];
    }

    /**
     * Incidents on monitors of the given sites, or on every monitor when null.
     *
     * @param  list<int>|null  $siteIds
     * @return Builder<SiteMonitorIncident>
     */
    private function incidents(?array $siteIds): Builder
    {
        if (! CapellCore::isPackageAvailable('capell-app/site-monitor')) {
            throw new LogicException('Site Monitor is not available.');
        }

        $query = SiteMonitorIncident::query();

        if ($siteIds !== null) {
            $query->whereHas('target', static fn (Builder $target): Builder => $target->whereIn('site_id', $siteIds));
        }

        return $query;
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return list<WeeklyDigestRowData>
     */
    private function incidentsPerMonitor(?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        if (! CapellCore::isPackageAvailable('capell-app/site-monitor')) {
            return [];
        }

        $previousStart = $rangeStart->subSeconds((int) $rangeStart->diffInSeconds($rangeEnd));
        $current = $this->incidentsByMonitor($siteIds, $rangeStart, $rangeEnd);
        $previous = $this->incidentsByMonitor($siteIds, $previousStart, $rangeStart);
        $names = SiteMonitorTarget::query()->whereKey(array_keys($current + $previous))->pluck('name', 'id');
        $rows = [];

        foreach ($current + $previous as $targetId => $unused) {
            $name = $names[$targetId] ?? null;

            if (is_string($name)) {
                $rows[] = new WeeklyDigestRowData($name, new WeeklyDigestMetricData($current[$targetId] ?? 0, $previous[$targetId] ?? 0), WeeklyDigestDirection::LowerIsBetter);
            }
        }

        return $rows;
    }

    /**
     * @param  list<int>|null  $siteIds
     * @return array<int, int>
     */
    private function incidentsByMonitor(?array $siteIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = [];
        $rows = $this->between($this->incidents($siteIds), 'opened_at', null, $start, $end)
            ->toBase()
            ->select('target_id')
            ->selectRaw('COUNT(*) as digest_count')
            ->groupBy('target_id')
            ->get();

        foreach ($rows as $row) {
            $counts[(int) $row->target_id] = (int) $row->digest_count;
        }

        return $counts;
    }
}
