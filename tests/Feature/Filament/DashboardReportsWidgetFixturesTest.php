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

it('serves distinct real publishing and content health widget fixtures', function (): void {
    $editor = config()->string('capell.roles.editor', 'editor');
    Role::findOrCreate($editor);
    $this->actingAsRole($editor);
    View::addNamespace('workbench', dirname(__DIR__, 5) . '/workbench/resources/views');
    require dirname(__DIR__, 3) . '/workbench/routes/screenshot-fixtures.php';

    $this->get('/screenshot-fixtures/dashboard-reports/widgets/publishing-trend')
        ->assertOk()->assertSee('Publishing trend')->assertDontSee('Content health');
    $this->get('/screenshot-fixtures/dashboard-reports/widgets/content-health')
        ->assertOk()->assertSee('Content health')->assertDontSee('Publishing trend');
});
