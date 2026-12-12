# Dashboard Reports reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/dashboard-reports`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Dashboard Reports is an **Available** Capell package in the **Capell Publishing** product group. It ships as `capell-app/dashboard-reports` and extends these surfaces: admin.

- Status: Available
- Tier: paid
- Bundle: publishing
- Composer package: `capell-app/dashboard-reports`
- Namespace: `Capell\DashboardReports`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\DashboardReports\Providers\DashboardReportsServiceProvider`
- `Capell\DashboardReports\Providers\AdminServiceProvider`

### Config files

- `packages/dashboard-reports/config/capell-dashboard-reports.php`

### Settings migrations

- `packages/dashboard-reports/database/settings/2026_12_08_000001_add_dashboard_reports_digest_settings.php`

### Settings classes

- `DashboardReportsDigestSettings`

### Filament classes

- `DashboardReportsPageTableExtender`
- `DashboardReportsDashboardSettingsContributor`
- `WeeklyDigestSettingsSchema`
- `ContentHealthFilamentWidget`
- `PublishingTrendChartFilamentWidget`

### Extension contracts

- `WeeklyDigestSection`

### Actions

- `BuildDefaultContentHealthAction`
- `BuildPublishingTrendAction`
- `BuildWeeklyDigestAction`
- `BuildWeeklyDigestSectionsAction`
- `ExportContentHealthCsvAction`
- `ExportPublishingTrendCsvAction`
- `SendDashboardReportDigestAction`

### Data objects

- `PublishingTrendData`
- `PublishingTrendPointData`
- `ResolvedDashboardReportsSettingsData`
- `WeeklyDigestData`
- `WeeklyDigestDayData`
- `WeeklyDigestInsightsData`
- `WeeklyDigestMetricData`
- `WeeklyDigestRowData`
- `WeeklyDigestSectionData`
- `WeeklyDigestSourceData`
- `WeeklyDigestStaffData`
- `WeeklyDigestTableData`
- `WeeklyDigestTrendingUrlData`

### Command signatures

- `capell:dashboard-reports:export`
- `capell:dashboard-reports:send-digest`

### Console command classes

- `ExportDashboardReportCommand`
- `SendDashboardReportDigestCommand`

### Manifest contributions

- `dashboard-widget: Capell\DashboardReports\Manifest\DashboardReportsDashboardFilamentWidgetsContribution`
- `setting: Capell\DashboardReports\Manifest\DashboardReportsDigestSettingsContribution`

### Health checks

- `Capell\DashboardReports\Health\DashboardReportsHealthCheck`

### Blade views

- `packages/dashboard-reports/resources/views/mail/partials/heading.blade.php`
- `packages/dashboard-reports/resources/views/mail/partials/list-row.blade.php`
- `packages/dashboard-reports/resources/views/mail/partials/share-row.blade.php`
- `packages/dashboard-reports/resources/views/mail/partials/tile.blade.php`
- `packages/dashboard-reports/resources/views/mail/weekly-digest-html.blade.php`
- `packages/dashboard-reports/resources/views/mail/weekly-digest-text.blade.php`
- `packages/dashboard-reports/resources/views/widgets/content-health.blade.php`


## Data Model

This package has no schema impact. It extends Capell through `dashboard-widget` contributions and `setting` contributions instead of declaring package-owned tables.

<!-- prettier-ignore-end -->
