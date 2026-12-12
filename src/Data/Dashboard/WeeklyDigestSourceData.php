<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

/**
 * Where visits came from, under a readable name: a search engine, Direct, a
 * campaign or the referring site's host. The share is this week's visits
 * from the source as a whole percentage of all of this week's visits.
 */
final class WeeklyDigestSourceData extends Data
{
    public function __construct(
        public readonly string $label,
        public readonly WeeklyDigestMetricData $visits,
        public readonly int $share,
    ) {}
}
