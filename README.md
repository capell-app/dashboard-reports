# Dashboard Reports

<!-- prettier-ignore-start -->

## What It Does

Dashboard Reports adds content health and publishing trend reports to the Capell admin dashboard, with CSV export and scheduled digest support.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/dashboard-reports).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/dashboard-reports).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.66`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/dashboard-reports`.

Editors see page health and publishing activity when they open the dashboard, and site owners can control which report widgets are visible.

## Who It Is For

**For developers:** Report queries, settings resolution, and exports live in focused Actions and providers, leaving the widgets thin and testable.

**For teams:** Teams can spot scheduled, expired, stale, or incomplete page records early and share the underlying data by export or digest.

## Quick Start

1. Install the package: `composer require capell-app/dashboard-reports`.
2. Open the package admin surface at `/admin` and confirm Dashboard Reports is available.

## Configure

- **Configuration files:** `config/capell-dashboard-reports.php`.
- **Commands:** `php artisan capell:dashboard-reports:export`, `php artisan capell:dashboard-reports:send-digest`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.66`.

## Screens And Workflow

![Publishing trend dashboard widget](docs/screenshots/publishing-trend-dashboard-widget.png)

![Dashboard report visibility settings](docs/screenshots/dashboard-report-settings.png)

- Publishing trend dashboard widget (admin).
- Content health dashboard widget (admin).
- Dashboard report visibility settings (admin).
- Publishing trend dashboard widget with admin sidebar menu open (admin).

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

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-dashboard-reports.php`](config/capell-dashboard-reports.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)

<!-- prettier-ignore-end -->
