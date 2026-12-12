<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Providers;

use Capell\Admin\Data\Extensions\ExtensionManagementSurfaceData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\DashboardReports\Bridges\Bookings\BookingsWeeklyDigestSection;
use Capell\DashboardReports\Bridges\Comments\CommentsWeeklyDigestSection;
use Capell\DashboardReports\Bridges\Events\EventsWeeklyDigestSection;
use Capell\DashboardReports\Bridges\FormBuilder\FormBuilderWeeklyDigestSection;
use Capell\DashboardReports\Bridges\LiveChat\LiveChatWeeklyDigestSection;
use Capell\DashboardReports\Bridges\Newsletter\NewsletterWeeklyDigestSection;
use Capell\DashboardReports\Bridges\SeoSuite\SeoSuiteWeeklyDigestSection;
use Capell\DashboardReports\Bridges\Shop\ShopWeeklyDigestSection;
use Capell\DashboardReports\Bridges\SiteMonitor\SiteMonitorWeeklyDigestSection;
use Capell\DashboardReports\Bridges\UrlManager\UrlManagerWeeklyDigestSection;
use Capell\DashboardReports\Console\Commands\ExportDashboardReportCommand;
use Capell\DashboardReports\Console\Commands\SendDashboardReportDigestCommand;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Filament\Settings\WeeklyDigestSettingsSchema;
use Capell\DashboardReports\Settings\DashboardReportsDigestSettings;
use Capell\DashboardReports\Support\Dashboard\DashboardReportWidgetRegistry;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestSectionRegistry;
use Illuminate\Console\Scheduling\Schedule;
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
        $this->app->singleton(WeeklyDigestSectionRegistry::class);

        // Each section names its own package, so the digest skips any whose package is not installed.
        $this->app->tag([
            ShopWeeklyDigestSection::class,
            BookingsWeeklyDigestSection::class,
            FormBuilderWeeklyDigestSection::class,
            NewsletterWeeklyDigestSection::class,
            CommentsWeeklyDigestSection::class,
            EventsWeeklyDigestSection::class,
            SiteMonitorWeeklyDigestSection::class,
            LiveChatWeeklyDigestSection::class,
            SeoSuiteWeeklyDigestSection::class,
            UrlManagerWeeklyDigestSection::class,
        ], WeeklyDigestSection::TAG);

        $this->registerSchedule(function (Schedule $schedule): void {
            if (config('capell-dashboard-reports.digest_schedule_enabled') !== true || ! $this->isPackageInstalled()) {
                return;
            }

            $day = config('capell-dashboard-reports.digest_schedule_day');
            $time = config('capell-dashboard-reports.digest_schedule_time');

            $schedule->command('capell:dashboard-reports:send-digest')
                ->weeklyOn(is_numeric($day) ? (int) $day : 1, is_string($time) && $time !== '' ? $time : '08:00')
                ->onOneServer()
                ->withoutOverlapping();
        });
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this->surface()->settingsClass(DashboardReportsDigestSettings::group(), DashboardReportsDigestSettings::class);
        $this->surface()->settingsSchema(DashboardReportsDigestSettings::group(), WeeklyDigestSettingsSchema::class);
        CapellAdmin::registerExtensionManagementSurface(ExtensionManagementSurfaceData::settings(
            packageName: self::$packageName,
            label: 'capell-dashboard-reports::dashboard.digest_settings_label',
            settingsGroup: DashboardReportsDigestSettings::group(),
            icon: 'heroicon-o-envelope',
        ));
    }
}
