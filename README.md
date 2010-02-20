# Dashboard Reports

<!-- prettier-ignore-start -->

## What This Plugin Adds

Dashboard Reports is an **Available**, **No schema impact** Capell package in the **Capell Publishing** product group. It ships as `capell-app/dashboard-reports` and extends these surfaces: admin.

Dashboard Reports adds content health and publishing trend reports to the Capell admin dashboard, with CSV export and scheduled digest support.

Editors see page health and publishing activity when they open the dashboard, and site owners can control which report widgets are visible.

Evidence: [`capell.json`](capell.json), [`src/Filament/Widgets/ContentHealthFilamentWidget.php`](src/Filament/Widgets/ContentHealthFilamentWidget.php), [`src/Filament/Widgets/PublishingTrendChartFilamentWidget.php`](src/Filament/Widgets/PublishingTrendChartFilamentWidget.php), [`src/Providers/DashboardReportsServiceProvider.php`](src/Providers/DashboardReportsServiceProvider.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`docs/screenshots.json`](docs/screenshots.json), [`src/Filament/Settings/Contributors/DashboardReportsDashboardSettingsContributor.php`](src/Filament/Settings/Contributors/DashboardReportsDashboardSettingsContributor.php), [`tests/Feature/Filament/DashboardReportsDashboardFilamentWidgetsTest.php`](tests/Feature/Filament/DashboardReportsDashboardFilamentWidgetsTest.php).

Status details:

- Status: Available
- Tier: premium
- Bundle: publishing
- Composer package: `capell-app/dashboard-reports`
- Namespace: `Capell\DashboardReports`
- Theme key: not applicable

## Why It Matters

**For developers:** Report queries, settings resolution, and exports live in focused Actions and providers, leaving the widgets thin and testable.

**For teams:** Teams can spot scheduled, expired, stale, or incomplete page records early and share the underlying data by export or digest.

Evidence: [`src/Actions/Dashboard/BuildDefaultContentHealthAction.php`](src/Actions/Dashboard/BuildDefaultContentHealthAction.php), [`src/Actions/Dashboard/BuildPublishingTrendAction.php`](src/Actions/Dashboard/BuildPublishingTrendAction.php), [`src/Support/Dashboard/DashboardReportWidgetRegistry.php`](src/Support/Dashboard/DashboardReportWidgetRegistry.php), [`tests/Feature/Actions/Dashboard/BuildPublishingTrendActionTest.php`](tests/Feature/Actions/Dashboard/BuildPublishingTrendActionTest.php), [`docs/admin-guide.md`](docs/admin-guide.md), [`tests/Feature/Actions/Dashboard/BuildDefaultContentHealthActionTest.php`](tests/Feature/Actions/Dashboard/BuildDefaultContentHealthActionTest.php), [`tests/Feature/Actions/Dashboard/ExportDashboardReportCsvActionTest.php`](tests/Feature/Actions/Dashboard/ExportDashboardReportCsvActionTest.php), [`tests/Feature/Actions/Dashboard/SendDashboardReportDigestActionTest.php`](tests/Feature/Actions/Dashboard/SendDashboardReportDigestActionTest.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Publishing trend dashboard widget](docs/screenshots/publishing-trend-dashboard-widget.png)

![Dashboard report visibility settings](docs/screenshots/dashboard-report-settings.png)

- Publishing trend dashboard widget (admin, required evidence).
- Content health dashboard widget (admin, supplementary evidence).
- Dashboard report visibility settings (admin, required evidence).
- Publishing trend dashboard widget with admin sidebar menu open (admin, supplementary evidence).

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

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
- Admin navigation: no admin page or resource contribution is declared.
- Admin/editor extensions: `dashboard-widget: DashboardReportsDashboardFilamentWidgetsContribution`.
- Permissions: no package permission declarations or Shield gates detected; host access rules still apply.
- Public routes: none declared.
- Database changes: no package migrations declared.
- Config: `config/capell-dashboard-reports.php`.
- Settings: no package settings declared.
- Queues or schedules: none declared.
- Cache tags: none declared.
- Commands: `capell:dashboard-reports:export`, `capell:dashboard-reports:send-digest`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/core`.
- Review package configuration before production-like verification: `config/capell-dashboard-reports.php`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |

## Quick Start

1. Install the package: `composer require capell-app/dashboard-reports`.
2. Open the package admin surface at `/screenshot-fixtures/dashboard-reports/dashboard` and confirm Dashboard Reports is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-dashboard-reports.php`](config/capell-dashboard-reports.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Focused tests: `vendor/bin/pest packages/dashboard-reports/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
