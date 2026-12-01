<?php

declare(strict_types=1);

use Capell\DashboardReports\Tests\DashboardReportsFilamentTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role;

// The fixture page renders inside the admin panel layout, which links to the
// panel's auth routes. Filament registers those only for a panel that exists at
// boot, so this needs the booted AdminPanelProvider rather than a panel
// registered inside the test.
uses(DashboardReportsFilamentTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    $this->previousScreenshotEnvironment = [
        'CAPELL_SCREENSHOT_FIXTURE' => getenv('CAPELL_SCREENSHOT_FIXTURE'),
        'CAPELL_SCREENSHOT_APP_PATH' => getenv('CAPELL_SCREENSHOT_APP_PATH'),
    ];
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());

    $editor = config()->string('capell.roles.editor', 'editor');
    Role::findOrCreate($editor);
    $this->actingAsRole($editor);
    View::addNamespace('workbench', dirname(__DIR__, 5) . '/workbench/resources/views');
    require dirname(__DIR__, 3) . '/workbench/routes/screenshot-fixtures.php';
});

afterEach(function (): void {
    foreach ($this->previousScreenshotEnvironment as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
});

it('serves distinct real publishing and content health widget fixtures', function (): void {
    $this->get('/screenshot-fixtures/dashboard-reports/widgets/publishing-trend')
        ->assertOk()->assertSee('Publishing trend')->assertDontSee('Content health');
    $this->get('/screenshot-fixtures/dashboard-reports/widgets/content-health')
        ->assertOk()->assertSee('Content health')->assertDontSee('Publishing trend');
});

it('refuses the widget fixtures in a selected application that is not disposable', function (): void {
    // The route once checked only the environment, so it served any local checkout, such as one on a real database.
    $application = sys_get_temp_dir() . '/capell-not-disposable-' . bin2hex(random_bytes(6));
    mkdir($application, 0700);
    $basePath = base_path();
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . $application);
    app()->setBasePath((string) realpath($application));

    try {
        expect(app()->environment())->toBe('testing');
        $this->get('/screenshot-fixtures/dashboard-reports/widgets/publishing-trend')->assertForbidden();
    } finally {
        app()->setBasePath($basePath);
        rmdir($application);
    }
});
