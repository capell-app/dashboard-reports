<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Settings\AdminSettings;
use Capell\Core\Models\Page;
use Capell\DashboardReports\Filament\Widgets\ContentHealthFilamentWidget;
use Capell\DashboardReports\Filament\Widgets\PublishingTrendChartFilamentWidget;
use Capell\DashboardReports\Providers\AdminServiceProvider;
use Capell\DashboardReports\Support\Dashboard\DashboardReportsContentHealthDataProvider;
use Capell\DashboardReports\Support\Dashboard\DashboardReportsSettingsResolver;
use Capell\DashboardReports\Support\Dashboard\DashboardReportWidgetRegistry;
use Capell\DashboardReports\Tests\DashboardReportsTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Panel;
use Illuminate\Support\Facades\View;

use function Pest\Livewire\livewire;

use Spatie\LaravelData\DataCollection;
use Spatie\Permission\Models\Role;

uses(DashboardReportsTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.editor', 'editor'));
});

it('serves distinct real publishing and content health widget fixtures', function (): void {
    $this->actingAsRole(config('capell.roles.editor', 'editor'));
    // The registry is already resolved here; the facade registration callback would run too late.
    filament()->registerPanel(Panel::make()->id('admin')->path('admin')->default());
    View::addNamespace('workbench', dirname(__DIR__, 5) . '/workbench/resources/views');
    require dirname(__DIR__, 3) . '/workbench/routes/screenshot-fixtures.php';

    $this->get('/screenshot-fixtures/dashboard-reports/widgets/publishing-trend')
        ->assertOk()->assertSee('Publishing trend')->assertDontSee('Content health');
    $this->get('/screenshot-fixtures/dashboard-reports/widgets/content-health')
        ->assertOk()->assertSee('Content health')->assertDontSee('Publishing trend');
});

it('registers dashboard-dashboard_reports dashboard widgets on the main dashboard', function (): void {
    expect(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::Main))
        ->toContain(PublishingTrendChartFilamentWidget::class)
        ->toContain(ContentHealthFilamentWidget::class);
});

it('exposes dashboard report widget registrations through a package registry', function (): void {
    $registrations = resolve(DashboardReportWidgetRegistry::class)->registrations();

    $publishingTrendRegistration = $registrations->firstWhere('widget', PublishingTrendChartFilamentWidget::class);
    $contentHealthRegistration = $registrations->firstWhere('widget', ContentHealthFilamentWidget::class);

    if ($publishingTrendRegistration === null || $contentHealthRegistration === null) {
        $this->fail('Expected both dashboard report widgets to be registered.');
    }

    expect($registrations->pluck('widget')->all())
        ->toContain(PublishingTrendChartFilamentWidget::class)
        ->toContain(ContentHealthFilamentWidget::class)
        ->and($publishingTrendRegistration['dashboards'])
        ->toBe([DashboardEnum::Main])
        ->and($contentHealthRegistration['dashboards'])
        ->toBe([DashboardEnum::Main]);
});

it('allows sibling packages to register dashboard report widgets without duplicate entries', function (): void {
    $registry = new DashboardReportWidgetRegistry;
    $registry
        ->register(ContentHealthFilamentWidget::class, DashboardEnum::Main)
        ->register(ContentHealthFilamentWidget::class, DashboardEnum::SystemHealth);

    app()->instance(DashboardReportWidgetRegistry::class, $registry);

    $method = new ReflectionMethod(AdminServiceProvider::class, 'registerDashboardFilamentWidgets');
    $method->invoke(new AdminServiceProvider(app()));

    expect(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::Main))
        ->toContain(PublishingTrendChartFilamentWidget::class)
        ->toContain(ContentHealthFilamentWidget::class)
        ->and(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::SystemHealth))
        ->toContain(ContentHealthFilamentWidget::class)
        ->and($registry->registrations()->filter(
            static fn (array $registration): bool => $registration['widget'] === ContentHealthFilamentWidget::class
                && $registration['dashboards'] === [DashboardEnum::Main],
        )->count())->toBe(1);
});

it('binds dashboard-dashboard_reports content health as the installed content health provider', function (): void {
    expect(app()->get(ContentHealthDataProvider::class))
        ->toBeInstanceOf(DashboardReportsContentHealthDataProvider::class);
});

it('resolves the configured stale page threshold for content health', function (): void {
    config()->set('capell-dashboard-reports.stale_page_threshold_days', 30);

    expect(resolve(DashboardReportsSettingsResolver::class)->settings()->stalePageThresholdDays)->toBe(30);
});

it('falls back to the default stale page threshold when configuration is invalid', function (mixed $configured, int $expected): void {
    config()->set('capell-dashboard-reports.stale_page_threshold_days', $configured);

    expect(resolve(DashboardReportsSettingsResolver::class)->settings()->stalePageThresholdDays)->toBe($expected);
})->with([
    'missing' => [null, 90],
    'not numeric' => ['soon', 90],
    'too small' => [0, 1],
    'too large' => [4000, 3650],
]);

it('does not replace another package content health provider', function (): void {
    $externalContentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public function build(): ContentHealthData
        {
            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $externalContentHealthDataProvider);

    $method = new ReflectionMethod(AdminServiceProvider::class, 'registerDashboardDataProviders');
    $method->invoke(new AdminServiceProvider(app()));

    expect(resolve(ContentHealthDataProvider::class))->toBe($externalContentHealthDataProvider);
});

it('uses dashboard-dashboard_reports-owned translations and views for dashboard-dashboard_reports widgets', function (): void {
    $contentHealthWidget = new ContentHealthFilamentWidget;
    $contentHealthView = (fn (): string => $this->view)->call($contentHealthWidget);

    expect((new PublishingTrendChartFilamentWidget)->getHeading())->toBe(__('capell-dashboard-reports::dashboard.widget_publishing_trend'))
        ->and($contentHealthView)->toBe('capell-dashboard-reports::widgets.content-health');
});

it('builds content health data once per request across canView and data', function (): void {
    $this->actingAsRole(config('capell.roles.editor', 'editor'));

    $countingContentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'scheduled_pages',
                        label: 'Scheduled pages',
                        count: 1,
                        filterUrl: null,
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $countingContentHealthDataProvider);

    expect(ContentHealthFilamentWidget::canView())->toBeTrue()
        ->and((new ContentHealthFilamentWidget)->data()->issues->count())->toBe(1)
        ->and($countingContentHealthDataProvider->buildCount)->toBe(1);
});

it('forgets content health data between request scopes', function (): void {
    $countingContentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'scheduled_pages',
                        label: 'Scheduled pages',
                        count: $this->buildCount,
                        filterUrl: null,
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $countingContentHealthDataProvider);

    $firstRequestData = (new ContentHealthFilamentWidget)->data();

    app()->forgetScopedInstances();

    $secondRequestData = (new ContentHealthFilamentWidget)->data();

    expect($countingContentHealthDataProvider->buildCount)->toBe(2)
        ->and(collect($firstRequestData->issues->items())->first()?->count)->toBe(1)
        ->and(collect($secondRequestData->issues->items())->first()?->count)->toBe(2);
});

it('builds content health data through the installed provider and widget data contract', function (): void {
    Page::factory()->pending()->create();

    $providerData = resolve(ContentHealthDataProvider::class)->build();

    $widgetContentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public function build(): ContentHealthData
        {
            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'custom_issue',
                        label: 'Custom issue',
                        count: 2,
                        filterUrl: '/admin/pages',
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $widgetContentHealthDataProvider);
    $widgetData = (new ContentHealthFilamentWidget)->data();

    $providerIssues = collect($providerData->issues->toArray())->keyBy('id');
    $firstWidgetIssue = collect($widgetData->issues->items())->first();

    throw_unless($firstWidgetIssue instanceof ContentHealthIssueData, RuntimeException::class, 'Expected content health widget to return a first issue.');

    expect($providerIssues)->toHaveKey('scheduled_pages')
        ->and($firstWidgetIssue->id)->toBe('custom_issue')
        ->and($firstWidgetIssue->count)->toBe(2);
});

it('hides content health when the provider has no issues', function (): void {
    $this->actingAsRole(config('capell.roles.editor', 'editor'));

    $emptyContentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $emptyContentHealthDataProvider);

    expect(ContentHealthFilamentWidget::canView())->toBeFalse()
        ->and($emptyContentHealthDataProvider->buildCount)->toBe(1);
});

it('hides content health for users outside the configured dashboard roles', function (): void {
    Role::findOrCreate('viewer');

    $this->actingAsRole('viewer');

    $contentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'scheduled_pages',
                        label: 'Scheduled pages',
                        count: 1,
                        filterUrl: null,
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $contentHealthDataProvider);

    expect(ContentHealthFilamentWidget::canView())->toBeFalse()
        ->and($contentHealthDataProvider->buildCount)->toBe(0);
});

it('hides content health when the dashboard setting is disabled', function (): void {
    $this->actingAsRole(config('capell.roles.editor', 'editor'));

    $settings = AdminSettings::instance();
    $settings->enabled_widgets = [
        ContentHealthFilamentWidget::settingsKey() => false,
    ];
    $settings->save();

    $contentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'scheduled_pages',
                        label: 'Scheduled pages',
                        count: 1,
                        filterUrl: null,
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $contentHealthDataProvider);

    expect(ContentHealthFilamentWidget::canView())->toBeFalse()
        ->and($contentHealthDataProvider->buildCount)->toBe(0);
});

it('renders content health issue links for an authenticated editor', function (): void {
    $this->actingAsRole(dashboardReportsEditorRole());

    $contentHealthDataProvider = new class implements ContentHealthDataProvider
    {
        public int $buildCount = 0;

        public function build(): ContentHealthData
        {
            $this->buildCount++;

            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'scheduled_pages',
                        label: 'Scheduled pages',
                        count: 3,
                        filterUrl: '/admin/pages?tableFilters%5Bdashboard_reports_health%5D%5Bvalue%5D=scheduled_pages',
                    ),
                ], DataCollection::class),
            );
        }
    };

    app()->instance(ContentHealthDataProvider::class, $contentHealthDataProvider);

    expect(ContentHealthFilamentWidget::canView())->toBeTrue();

    livewire(ContentHealthFilamentWidget::class)
        ->assertOk()
        ->assertSee('Scheduled pages')
        ->assertSeeHtml('tableFilters%5Bdashboard_reports_health%5D%5Bvalue%5D=scheduled_pages');

    expect($contentHealthDataProvider->buildCount)->toBe(1);
});

function dashboardReportsEditorRole(): string
{
    $role = config('capell.roles.editor', 'editor');

    throw_unless(is_string($role), RuntimeException::class, 'The dashboard editor role must be configured as a string.');

    return $role;
}
