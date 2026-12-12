<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Tests;

use Capell\Core\Facades\CapellCore;
use Capell\Shop\Providers\ShopServiceProvider;
use Capell\ShopAdmin\Providers\ShopAdminServiceProvider;
use Illuminate\Foundation\Application;
use Override;

/** Dashboard Reports with Shop installed, so orders are placed through Shop's own actions and checked by its own policies. */
class DashboardReportsWithShopTestCase extends DashboardReportsTestCase
{
    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            ...parent::getPackageProviders($app),
            ShopServiceProvider::class,
            ShopAdminServiceProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(ShopServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(ShopAdminServiceProvider::$packageName);
    }
}
