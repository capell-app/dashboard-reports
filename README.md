# Dashboard Reports

<!-- prettier-ignore-start -->

The admin dashboard gets two cards. Publishing trend is a line chart of published pages across the date range you're looking at, with the number of pages waiting to go live. Content health counts pages that may need attention, from expired ones to published ones untouched for 90 days by default.

Each person sees only the sites they have access to, and each card can be switched off in dashboard settings. These reports can be exported as a CSV file or sent as a weekly email digest. Both run from the command line, so a developer sets them up, and the digest goes out only when they run it or add it to a schedule. The digest is the only thing that leaves your site.

Pages with no web address are counted beside "Pages without URLs". Click any count above zero and the page list opens showing just those pages.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/dashboard-reports).
- **Licence:** Published under MIT in `composer.json`.
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.100`, `capell-app/core ^1.0.100`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/dashboard-reports`.

## Quick Start

1. Install the package: `composer require capell-app/dashboard-reports`.
2. Open the package admin surface at `/admin` and confirm Dashboard Reports is available.

## For Developers

Report queries, settings resolution, and exports live in focused Actions and providers, leaving the widgets thin and testable.

## Configure

- **Configuration files:** `config/capell-dashboard-reports.php`.
- **Admin settings:** `Capell\DashboardReports\Settings\DashboardReportsDigestSettings`.
- **Commands:** `php artisan capell:dashboard-reports:export`, `php artisan capell:dashboard-reports:send-digest`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.100`, `capell-app/core ^1.0.100`.

## Screens And Workflow

![Publishing trend dashboard widget](docs/screenshots/publishing-trend-dashboard-widget.png)

![Dashboard report visibility settings](docs/screenshots/dashboard-report-settings.png)

- Publishing trend dashboard widget (admin).
- Content health dashboard widget (admin).
- Dashboard report visibility settings (admin).
- Publishing trend dashboard widget with admin sidebar menu open (admin).
- Close-up of the content health list (admin).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`.
- Admin navigation: no admin page or resource contribution is declared.
- Admin/editor extensions: `dashboard-widget: DashboardReportsDashboardFilamentWidgetsContribution`.
- Permissions: `View:InsightsPage`, `View:SearchRankingsPage`.
- Public routes: none declared.
- Database changes: no package migrations declared.
- Config: `config/capell-dashboard-reports.php`.
- Settings: `Capell\DashboardReports\Settings\DashboardReportsDigestSettings`.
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
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-dashboard-reports.php`](config/capell-dashboard-reports.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Bookings](../bookings/README.md), [Comments](../comments/README.md), [Events](../events/README.md), [Form Builder](../form-builder/README.md), [Insights](../insights/README.md), [Live Chat](../live-chat/README.md), [Newsletter](../newsletter/README.md), [Publishing Studio](../publishing-studio/README.md), [SEO Checks](../seo-suite/README.md), [Shop](../shop/README.md), [Shop Admin](../shop-admin/README.md), [Site Monitor](../site-monitor/README.md), [Redirects](../url-manager/README.md).

<!-- prettier-ignore-end -->
