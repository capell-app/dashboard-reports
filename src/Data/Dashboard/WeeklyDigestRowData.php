<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Capell\DashboardReports\Enums\WeeklyDigestDirection;
use Spatie\LaravelData\Data;

/**
 * One line of a digest table: a figure this week against last week. A row
 * with a currency holds money in minor units. A row with a url links its
 * label to that admin page, such as the form that turns a not-found address
 * into a redirect; only links the digest builds go there, never text a
 * visitor chose.
 */
final class WeeklyDigestRowData extends Data
{
    public function __construct(
        public readonly string $label,
        public readonly WeeklyDigestMetricData $metric,
        public readonly WeeklyDigestDirection $better = WeeklyDigestDirection::HigherIsBetter,
        public readonly ?string $detail = null,
        public readonly ?string $currency = null,
        public readonly ?string $url = null,
    ) {}

    /** Whether this week counts as better, worse or the same as last week. */
    public function trend(): int
    {
        $change = $this->metric->change() <=> 0;

        return $this->better === WeeklyDigestDirection::HigherIsBetter ? $change : -$change;
    }
}
