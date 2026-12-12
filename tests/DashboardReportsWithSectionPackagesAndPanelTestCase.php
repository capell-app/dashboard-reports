<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Tests;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Override;

/** The section packages with the admin panel booted, so a section's admin links can be built. */
class DashboardReportsWithSectionPackagesAndPanelTestCase extends DashboardReportsWithSectionPackagesTestCase
{
    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...array_values(parent::getPackageProviders($app)), AdminPanelProvider::class];
    }
}
