<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Tests;

use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Override;

abstract class DashboardReportsFilamentTestCase extends DashboardReportsTestCase
{
    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...array_values(parent::getPackageProviders($app)), AdminPanelProvider::class];
    }
}
