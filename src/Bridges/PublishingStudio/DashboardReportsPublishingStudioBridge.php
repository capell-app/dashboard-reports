<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Bridges\PublishingStudio;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Page;
use Capell\PublishingStudio\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * The only place Dashboard Reports reads Publishing Studio. It returns null
 * unless Publishing Studio is installed, so the digest leaves its line out.
 */
final class DashboardReportsPublishingStudioBridge
{
    /**
     * Workspaces waiting for review. A workspace has no site of its own, so a
     * recipient limited to some sites counts only the workspaces holding a
     * page on one of those sites.
     *
     * @param  list<int>|null  $siteIds  Null for a recipient who can see every site.
     * @return int|null Null without Publishing Studio.
     */
    public static function workspacesInReview(?array $siteIds): ?int
    {
        if (! (CapellCore::isPackageAvailable('capell-app/publishing-studio') && CapellCore::isPackageInstalled('capell-app/publishing-studio'))) {
            return null;
        }

        $query = Workspace::query()->inReview();

        if ($siteIds !== null) {
            $query->whereIn('id', DB::table((new Page)->getTable())
                ->where('workspace_id', '>', 0)
                ->whereIn('site_id', $siteIds)
                ->select('workspace_id'));
        }

        return $query->count();
    }
}
