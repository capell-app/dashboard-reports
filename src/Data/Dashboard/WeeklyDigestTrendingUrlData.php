<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Data\Dashboard;

use Spatie\LaravelData\Data;

/**
 * One of the most viewed URLs of the week, with its views against the week
 * before. The path is the one Insights groups views by; the title is the
 * name of the page at that path, when there is one. The site is named only
 * when the list mixes URLs from more than one site.
 */
final class WeeklyDigestTrendingUrlData extends Data
{
    public function __construct(
        public readonly string $path,
        public readonly WeeklyDigestMetricData $views,
        public readonly ?string $site = null,
        public readonly ?string $title = null,
    ) {}
}
