<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Support\Dashboard;

use Capell\Admin\Support\AdminPanelEntrypoint;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Throwable;

/** Admin links for the digest's "View all", left out when the admin panel cannot build them. */
final class WeeklyDigestUrls
{
    /** The admin home, for the digest's "Open your dashboard" button. */
    public static function dashboard(): string
    {
        try {
            return Filament::getPanel(AdminPanelEntrypoint::panel())?->getUrl() ?? url(AdminPanelEntrypoint::panelPath());
        } catch (Throwable) {
            return url(AdminPanelEntrypoint::panelPath());
        }
    }

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, mixed>  $parameters
     */
    public static function resource(string $resource, array $parameters = []): ?string
    {
        try {
            return $resource::getUrl('index', $parameters);
        } catch (Throwable) {
            return null;
        }
    }
}
