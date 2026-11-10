# Dashboard Reports reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/dashboard-reports`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Dashboard Reports is an **Available**, **No schema impact** Capell package in the **Capell Publishing** product group. It ships as `capell-app/dashboard-reports` and extends these surfaces: admin.

- Status: Available
- Tier: premium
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

### Filament classes

- `DashboardReportsPageTableExtender`
- `DashboardReportsDashboardSettingsContributor`
- `ContentHealthFilamentWidget`
- `PublishingTrendChartFilamentWidget`

### Actions

- `BuildDefaultContentHealthAction`
- `BuildPublishingTrendAction`
- `ExportContentHealthCsvAction`
- `ExportPublishingTrendCsvAction`
- `SendDashboardReportDigestAction`

### Data objects

- `PublishingTrendData`
- `PublishingTrendPointData`
- `ResolvedDashboardReportsSettingsData`

### Command signatures

- `capell:dashboard-reports:export`
- `capell:dashboard-reports:send-digest`

### Console command classes

- `ExportDashboardReportCommand`
- `SendDashboardReportDigestCommand`

### Manifest contributions

- `dashboard-widget: Capell\DashboardReports\Manifest\DashboardReportsDashboardFilamentWidgetsContribution`

### Health checks

- `Capell\DashboardReports\Health\DashboardReportsHealthCheck`

### Blade views

- `packages/dashboard-reports/resources/views/widgets/content-health.blade.php`


## Data Model

This package has no schema impact. It extends Capell through `dashboard-widget` contributions instead of declaring package-owned tables.

<!-- prettier-ignore-end -->
