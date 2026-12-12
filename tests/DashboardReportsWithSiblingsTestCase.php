<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Tests;

use Capell\Core\Facades\CapellCore;
use Capell\Insights\Providers\InsightsServiceProvider;
use Capell\PublishingStudio\Models\Workspace;
use Capell\PublishingStudio\Providers\PublishingStudioServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Application;
use Override;

/**
 * Dashboard Reports with Insights and Publishing Studio installed, so their
 * tables exist and the digest sees them as present.
 */
class DashboardReportsWithSiblingsTestCase extends DashboardReportsTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Publishing Studio's own provider registers this; the digest only needs the model.
        Relation::morphMap(['workspace' => Workspace::class]);
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(InsightsServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(PublishingStudioServiceProvider::$packageName);
    }
}
