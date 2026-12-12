<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Actions\Dashboard;

use Capell\Admin\Support\Dashboard\DashboardSiteEvaluator;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestSectionData;
use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestSectionPreferences;
use Capell\DashboardReports\Support\Dashboard\WeeklyDigestSectionRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The package sections of one recipient's digest, in the order set in the
 * digest settings. A section is left out when its package is not installed,
 * the recipient opted out, they may not see that area on any of their sites,
 * or it has nothing to show for either week.
 *
 * @method static list<WeeklyDigestSectionData> run(Authenticatable $actor, list<int>|null $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd)
 */
final class BuildWeeklyDigestSectionsAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  list<int>|null  $siteIds  Null for a recipient who can see every site.
     * @return list<WeeklyDigestSectionData>
     */
    public function handle(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $sections = resolve(WeeklyDigestSectionRegistry::class)->ordered();

        if ($actor instanceof Model) {
            $sections = resolve(WeeklyDigestSectionPreferences::class)->wantedBy($actor, $sections);
        }

        $built = [];

        foreach ($sections as $section) {
            $sectionSiteIds = $this->sitesAllowing($section, $actor, $siteIds);

            if ($sectionSiteIds === []) {
                continue;
            }

            $tables = array_values(array_filter(
                $section->tables($actor, $sectionSiteIds, $rangeStart, $rangeEnd),
                static fn (WeeklyDigestTableData $table): bool => ! $table->isEmpty(),
            ));

            if ($tables !== []) {
                $built[] = new WeeklyDigestSectionData($section->key(), $tables);
            }
        }

        return $built;
    }

    /**
     * The recipient's sites where they may see this section's area. A site
     * role holds on one site at a time, so each site is checked inside its
     * own permission context. The section then builds its figures once
     * across those sites, so nothing two sites share is counted twice.
     *
     * @param  list<int>|null  $siteIds
     * @return list<int>|null Null for every site.
     */
    private function sitesAllowing(WeeklyDigestSection $section, Authenticatable $actor, ?array $siteIds): ?array
    {
        if ($siteIds === null) {
            return $section->allows($actor) ? null : [];
        }

        $evaluator = resolve(DashboardSiteEvaluator::class);

        return array_values(array_filter(
            $siteIds,
            static fn (int $siteId): bool => $evaluator->allows($actor, $siteId, static fn (): bool => $section->allows($actor)),
        ));
    }
}
