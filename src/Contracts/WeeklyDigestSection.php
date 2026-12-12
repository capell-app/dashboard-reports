<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Contracts;

use Capell\DashboardReports\Data\Dashboard\WeeklyDigestTableData;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A section another package adds to the weekly site digest. Tag it from a
 * service provider: $this->app->tag([MySection::class], WeeklyDigestSection::TAG).
 *
 * The digest shows a section only when its package is installed, the
 * recipient has not opted out of it and allows() holds for them. Sections
 * with nothing in either week are left out.
 */
interface WeeklyDigestSection
{
    public const string TAG = 'capell.dashboard-reports.weekly-digest-section';

    /** A stable key, stored in the section order and in each person's preferences. */
    public function key(): string;

    /** The name shown in the digest settings and in notification preferences. */
    public function label(): string;

    /** The Composer package that must be installed for the section to appear. */
    public function package(): string;

    /** Whether recipients get the section until they opt out, or only once they opt in. */
    public function enabledByDefault(): bool;

    /**
     * Whether the recipient may see this area. The digest asks once for each
     * site the recipient works on, inside that site's permission context.
     */
    public function allows(Authenticatable $actor): bool;

    /**
     * This week's and last week's figures across the given sites, or every
     * site when null. The sites are those the recipient works on where
     * allows() held. The digest asks once per recipient, outside any one
     * site's permission context, so something several sites share (such as
     * a store serving two sites) is counted once. Each row declares whether
     * up or down is better.
     *
     * @param  list<int>|null  $siteIds
     * @return list<WeeklyDigestTableData>
     */
    public function tables(Authenticatable $actor, ?array $siteIds, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array;
}
