<?php

declare(strict_types=1);

use Capell\Core\Actions\EnablePackageAction;
use Capell\Core\Data\Manifest\ExtensionProviderData;
use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Support\Dashboard\DashboardReportWidgetRegistry;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('dashboard-reports');
});

it('loads its main provider when enabled in an already booted application', function (): void {
    InstalledRuntimeState::run(static function (): void {
        $manifest = InstalledRuntimeParity::manifest('dashboard-reports');
        $app = InstalledRuntimeTestCase::boot($manifest, false, includeTarget: false);
        expect($app->bound(DashboardReportWidgetRegistry::class))->toBeFalse();

        $package = CapellCore::getPackage($manifest['name']);
        throw_unless($package->manifest !== null, RuntimeException::class);
        $package->manifest->providers = ExtensionProviderData::from($manifest['providers']);
        EnablePackageAction::run($package);

        expect($app->bound(DashboardReportWidgetRegistry::class))->toBeTrue();
    });
});
