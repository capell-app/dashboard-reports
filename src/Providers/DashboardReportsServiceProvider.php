<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Providers;

use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\DashboardReports\Console\Commands\ExportDashboardReportCommand;
use Capell\DashboardReports\Console\Commands\SendDashboardReportDigestCommand;
use Capell\DashboardReports\Support\Dashboard\DashboardReportWidgetRegistry;
use Override;
use Spatie\LaravelPackageTools\Package;

final class DashboardReportsServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-dashboard-reports';

    public static string $packageName = 'capell-app/dashboard-reports';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile(self::$name)
            ->hasTranslations()
            ->hasViews(self::$name)
            ->hasCommands([
                ExportDashboardReportCommand::class,
                SendDashboardReportDigestCommand::class,
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        parent::registeringPackage();

        $this->app->register(AdminServiceProvider::class);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->singleton(DashboardReportWidgetRegistry::class);
    }

    // Enrol the main provider for late enable; its bootstrap plumbing stays available before installation.
    #[Override]
    protected function bootInstalledRuntime(): void {}
}
